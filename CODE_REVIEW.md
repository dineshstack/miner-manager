# Part 2: Code review

This is the code I was asked to review:

```php
public function updatePool(Request $request, $minerId)
{
    $miner = Miner::find($minerId);
    $miner->pool_url = $request->pool_url;
    $miner->worker = $request->worker;
    $miner->save();
    return back();
}

public function avatar(Request $request)
{
    $file = $request->file('avatar');
    $file->move(public_path('uploads'), $file->getClientOriginalName());
    return back();
}
```

Short version: I wouldn't merge either method. `updatePool()` lets any logged-in user point anyone's miners at their own pool, which is plain theft of hashrate. `avatar()` lets anyone put a PHP file in the web root, and depending on how the server is set up, run it. Both are fixable, and the version at the bottom is the code this repo actually runs.

I've grouped my comments into things that block the merge, things I'd want fixed in the same PR, and minor points. Within each group they're in the order I'd fix them.

One assumption: I can't see the routes, so I'm assuming both already sit behind the `auth` middleware. If they don't, everything below gets worse, because anyone on the internet could do it.

## updatePool()

### Blocks the merge

**1. Anyone can change anyone's miner.**
`Miner::find($minerId)` loads whatever ID is in the URL, and nothing checks that the miner belongs to the person asking. So I log in, try `/miners/1/pool`, `/miners/2/pool` and so on, and point every miner on the platform at my pool. Their hashrate now pays me. This is the worst bug here: it's direct theft and it takes a ten-line script.

Fix: a policy that only lets the owner through, checked on the route. I'd return 404 rather than 403 to a non-owner, so they get the same answer as for a miner that doesn't exist.

**2. Nothing is validated.**
Whatever comes in goes straight into the database and from there into the miner's config. That includes:

- any scheme, or something that isn't a URL at all;
- `stratum+tcp://real-pool.com:3333@attacker.net:3333`, which looks like the real pool to a person reading it, but the host is `attacker.net` (everything before the `@` is a username);
- a newline followed by extra lines, if the value ever gets written into a config file for the miner;
- an empty string, or a megabyte of text.

Fix: accept exactly `stratum+tcp://host:port` or `stratum+ssl://host:port` and nothing else.

### Should be fixed in this PR

**3. There's no audit trail.**
When a customer says "my rigs mined for someone else for three days", we need to answer who changed the pool, from what, to what, when, and from which IP. Right now we can't. For a setting that decides who gets paid, I'd treat that as required.

**4. There's no rate limit.**
Together with problem 1, a script can walk every miner ID in seconds. Even with problem 1 fixed, a hijacked account shouldn't be able to re-point a whole farm in one burst.

**5. A stolen session is enough.**
If someone gets a session cookie (XSS, a shared computer, malware), they can redirect payouts without knowing the password. I'd ask for the password again before this change, the way a bank does before you add a new payee.

**6. It also overwrites `worker`.**
The method is called `updatePool`, but it sets the worker name too. On most pools the worker name carries the payout account (`account.rig1`), so it's just as sensitive as the URL, and here it's unvalidated and unaudited as well. If the form doesn't send `worker`, `$request->worker` is `null`, so the value gets wiped, or the save fails with a 500 if the column is `NOT NULL`. I'd take it out of this method and give it its own endpoint if it needs to be editable.

**7. An unknown ID crashes.**
`find()` returns `null` for an ID that doesn't exist, and the next line throws "Attempt to assign property on null". The user gets a 500, plus a stack trace if `APP_DEBUG` is ever left on in production. Route model binding (`Miner $miner`) gives a clean 404 instead.

### Minor

**8. It reads raw input.**
`$request->pool_url` will take the value from the body or the query string. Only validated data should reach the model. Also worth checking: this route has to be a PUT (or POST) inside the `web` group so CSRF protection applies. If it were ever a GET, a link in an email would be enough to change someone's pool.

**9. The update and the audit row belong together.**
Once there is an audit log, the miner update and the log entry should be written in one transaction with the miner row locked. Otherwise two requests at the same moment can both record the same "old" URL, and the log stops matching what happened.

**10. Small stuff.**
`$minerId` has no type and the method has no return type. `back()` relies on the `Referer` header, which browsers don't always send, and the user gets no message saying whether anything changed.

## avatar()

### Blocks the merge

**1. Remote code execution.**
The file is saved inside the web root (`public/uploads`) under whatever name the uploader picked. Upload `shell.php`, then open `/uploads/shell.php`. Whether PHP runs it depends on the server: Apache with PHP set up the usual way will, and so will Nginx with the common `location ~ \.php$` block. Either way the server config is the only thing between us and a compromise, and the app shouldn't depend on that. If it runs, the attacker can read `.env`, the database and anything else the web user can reach.

**2. `.htaccess` uploads.**
On Apache, where `.htaccess` files are allowed (`AllowOverride`), I can upload a `.htaccess` containing `AddType application/x-httpd-php .jpg`. From then on every `.jpg` in that folder runs as PHP. This is the "PHP file renamed to .jpg" case from the brief, and checking extensions doesn't help with it at all.

**3. Stored XSS.**
Upload an `.html` or `.svg` file with a script in it and it's served from our own domain. Anyone who opens the link runs that script on our origin, logged in as themselves. It can read the CSRF token from any page and change that user's pool URLs.

### Should be fixed in this PR

**4. Checking the extension isn't enough.**
The obvious fix is "only allow .jpg and .png". That still lets through a real JPEG with PHP in its comment field, or a PHP file whose first bytes look like a JPEG header. A file like that runs if anything ever `include`s it (a local file inclusion bug somewhere else in the app), or on Nginx through the old `/uploads/avatar.jpg/x.php` path-info trick when `cgi.fix_pathinfo=1` and PHP-FPM's `security.limit_extensions` has been loosened. The real fix is to decode the image, re-encode it into a new file, and keep it out of the web root.

**5. The uploader picks the file name.**
Everyone who uploads `avatar.jpg` overwrites everyone else's. Names are guessable, so you can find other users' pictures. And original file names often leak personal details (`passport-scan-john-smith.jpg`). Symfony's `move()` strips directory parts, so `../../` doesn't get anywhere, but I'd rather we pick the name ourselves than rely on that.

**6. No checks on type or size.**
Anything can be uploaded. The only size limit is PHP's `upload_max_filesize`, and with no rate limit and free choice of names, a script can fill the disk. If the request has no file, `$file` is `null` and `->move()` throws a 500.

**7. The file isn't linked to the user.**
Nothing is saved on the user record, so the app has no idea which file is whose, and old files are never cleaned up.

**8. It keeps EXIF data.**
A photo straight off a phone often has GPS coordinates in it. Storing and serving the original file publishes where the photo was taken, which is often the user's home.

### Minor

**9. No rate limit.**
Unlimited uploads per minute (see 6).

## The version I'd ship

This is the code the app in this repo runs, with the longer comments trimmed. Each piece is its own file there.

### Routes and rate limit

```php
// routes/web.php, inside Route::middleware('auth')->group(...)
Route::put('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
    ->middleware(['password.confirm', 'throttle:pool-updates'])
    ->can('update', 'miner')
    ->name('miners.pool.update');

Route::post('/profile/avatar', [AvatarController::class, 'update'])
    ->middleware('throttle:avatar-uploads')
    ->name('avatar.update');

Route::get('/avatars/{user}', [AvatarController::class, 'show'])->name('avatar.show');
```

Laravel sorts route middleware by priority, so the pool route really runs in this order: login check, rate limit, route model binding, password confirmation, then the policy. The form request only validates once the controller is called, after all of that. Two useful things follow. Guessing IDs still uses up the rate limit. And a non-owner is stopped before we look at what they sent, so validation errors can't tell them anything.

```php
// AppServiceProvider::boot()
RateLimiter::for('pool-updates', function (Request $request) {
    return [
        Limit::perMinute(5)->by('user:'.$request->user()?->getAuthIdentifier()),
        Limit::perMinute(20)->by('ip:'.$request->ip()),
    ];
});
```

Five changes a minute is plenty for a person and slows a script right down. The per-IP limit catches someone spreading requests across several accounts.

### Policy

```php
// app/Policies/MinerPolicy.php
public function update(User $user, Miner $miner): Response
{
    return $this->ownerOnly($user, $miner);
}

private function ownerOnly(User $user, Miner $miner): Response
{
    return $miner->user()->is($user)
        ? Response::allow()
        : Response::denyAsNotFound();
}
```

### Validation

```php
// app/Http/Requests/UpdateMinerPoolRequest.php
public function rules(): array
{
    return [
        'pool_url' => ['required', 'string', new StratumUrl],
    ];
}
```

`App\Rules\StratumUrl` only accepts `stratum+tcp://host:port` or `stratum+ssl://host:port`. The scheme has to be lower case, the host a valid hostname, IPv4 address or bracketed IPv6 address, the port between 1 and 65535, and the whole value 255 characters at most. Usernames, passwords, paths, query strings, fragments, whitespace and control characters are all rejected. `tests/Unit/StratumUrlTest.php` has 36 cases for it.

Only `pool_url` is in the rules, so if someone also sends `worker` or `user_id`, it never reaches the model.

### Controller and action

```php
// app/Http/Controllers/MinerController.php
public function updatePool(UpdateMinerPoolRequest $request, Miner $miner, ChangeMinerPool $changeMinerPool): RedirectResponse
{
    $changed = $changeMinerPool->handle(
        miner: $miner,
        newPoolUrl: $request->validated('pool_url'),
        actor: $request->user(),
        ip: $request->ip(),
        userAgent: $request->userAgent(),
    );

    return redirect()
        ->route('miners.pool.edit', $miner)
        ->with('status', $changed ? 'Pool URL updated.' : 'That is already the pool URL. Nothing changed.');
}
```

```php
// app/Actions/Miners/ChangeMinerPool.php
public function handle(Miner $miner, string $newPoolUrl, User $actor, ?string $ip, ?string $userAgent): bool
{
    return DB::transaction(function () use ($miner, $newPoolUrl, $actor, $ip, $userAgent): bool {
        $locked = Miner::query()->whereKey($miner->getKey())->lockForUpdate()->firstOrFail();

        $oldPoolUrl = $locked->pool_url;

        if ($oldPoolUrl === $newPoolUrl) {
            return false;
        }

        $locked->pool_url = $newPoolUrl;
        $locked->save();

        $locked->poolChanges()->create([
            'user_id' => $actor->getKey(),
            'old_pool_url' => $oldPoolUrl,
            'new_pool_url' => $newPoolUrl,
            'ip_address' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 512),
        ]);

        $miner->setRawAttributes($locked->getAttributes(), true);

        return true;
    });
}
```

The row lock means two changes at the same moment can't both read the same old URL. The update and the log entry commit together or not at all, and if the URL hasn't changed, nothing is written. The last line copies the saved values back onto the model the controller is holding.

The `miner_pool_changes` table is append-only. The model throws if anything tries to update or delete a row, and the table has no foreign keys on purpose, so deleting a miner or a user doesn't take its history with it. In production I'd also give the app's database user only INSERT and SELECT on that table.

The worker name isn't touched here any more. If it needs to be editable, it should get its own validated and audited endpoint, for the reason in problem 6.

### Avatar upload

```php
// app/Http/Requests/UpdateAvatarRequest.php
'avatar' => [
    'required',
    'file',
    'max:4096', // kilobytes
    'mimes:jpg,jpeg,png,webp',
    'dimensions:min_width=64,min_height=64,max_width=4096,max_height=4096',
],
```

These rules are a first filter, not the real protection. `mimes` sniffs the first few bytes, so a PHP file that starts with a JPEG header gets past it. The real work happens in `AvatarProcessor`:

```php
// app/Services/AvatarProcessor.php
public function store(UploadedFile $file): string
{
    $sourcePath = $file->getRealPath();

    if (! $file->isValid() || $sourcePath === false || ! is_readable($sourcePath)) {
        throw $this->invalid();
    }

    // 1. Sniff the real type from the file's bytes.
    $info = @getimagesize($sourcePath);

    if ($info === false || ! isset(self::FORMATS[$info[2]])) {
        throw $this->invalid();
    }

    [$width, $height, $type] = $info;

    if ($width < 1 || $height < 1 || $width * $height > self::MAX_SOURCE_PIXELS) {
        throw $this->invalid('The image is too large. The maximum is 4096 × 4096 pixels.');
    }

    // 2. Decode it. Anything that isn't really an image fails here.
    $source = @imagecreatefromstring((string) file_get_contents($sourcePath));

    if (! $source instanceof GdImage) {
        throw $this->invalid();
    }

    // 3. Re-encode fresh pixels into a new file.
    $extension = self::FORMATS[$type];
    $bytes = $this->encode($this->squareCrop($source, $width, $height), $extension);

    // 4 + 5. Our own random name, on the private disk.
    $storedPath = self::DIRECTORY.'/'.Str::uuid().'.'.$extension;

    if (! Storage::disk(self::DISK)->put($storedPath, $bytes)) {
        throw new RuntimeException('Could not store the avatar.');
    }

    return $storedPath;
}
```

What each step is there for:

- The type comes from the bytes, so the file name and the Content-Type the browser sent don't matter.
- The size is read from the header before decoding, so a small file that would expand to 20,000 × 20,000 pixels in memory (a decompression bomb) is rejected first. The original code never decoded anything, so it didn't have this problem; it only matters once we start decoding.
- GD can't decode PHP, HTML or SVG, so anything that isn't really an image fails there.
- A real JPEG with PHP hidden in a comment does decode, but re-encoding only keeps the pixels. The comment, the EXIF data (GPS included) and anything appended after the image are gone. The output is always a 512 × 512 JPEG or PNG.
- We pick the name (a random UUID) and the extension.
- The file goes to `storage/app/private`, which the web server has no route to.

```php
// app/Http/Controllers/AvatarController.php
public function update(UpdateAvatarRequest $request, AvatarProcessor $processor): RedirectResponse
{
    $user = $request->user();

    // Validates, decodes and re-encodes; throws a ValidationException for anything that isn't a real image.
    $newPath = $processor->store($request->file('avatar'));

    $oldPath = $user->avatar_path;
    $user->forceFill(['avatar_path' => $newPath])->save();

    if ($oldPath) {
        Storage::disk(AvatarProcessor::DISK)->delete($oldPath);
    }

    return redirect()->route('profile.show')->with('status', 'Profile picture updated.');
}

public function show(User $user): StreamedResponse
{
    $path = $user->avatar_path;
    $disk = Storage::disk(AvatarProcessor::DISK);

    abort_unless(
        is_string($path) && str_starts_with($path, AvatarProcessor::DIRECTORY.'/') && $disk->exists($path),
        404,
    );

    $contentType = AvatarProcessor::contentTypeFor($path);

    return $disk->response($path, 'avatar.'.pathinfo($path, PATHINFO_EXTENSION), [
        'Content-Type' => $contentType,
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; sandbox",
        'Cache-Control' => 'private, max-age=86400',
    ]);
}
```

The path is stored on the user now, and the old file is deleted when a new one replaces it. Because avatars aren't in `public/` any more, `show()` streams them. We set the Content-Type ourselves, `nosniff` stops the browser guessing a different one, and the `sandbox` CSP means a script wouldn't run even if one somehow got into the file. The path check makes sure we only ever serve files from the avatars folder.

### Server

Even with all that, I don't want PHP running anything except `public/index.php`:

```nginx
# deploy/nginx.conf
location = /index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    fastcgi_param DOCUMENT_ROOT $realpath_root;
    fastcgi_pass unix:/run/php/php8.3-fpm-miners.sock;
    fastcgi_hide_header X-Powered-By;
}

# Any other .php request (e.g. /uploads/shell.php or /avatar.jpg/x.php) is never executed or served.
location ~ \.php$ {
    return 404;
}
```

```ini
; deploy/php-fpm-pool.conf
security.limit_extensions = .php
php_admin_value[cgi.fix_pathinfo] = 0
```

Any one of these layers stops the "PHP renamed to .jpg" attack on its own. I still want all of them, because sooner or later someone will change the code or the server and undo one without noticing.
