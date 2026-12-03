# Part 2 — Code review

## The code under review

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

## Problems in `updatePool()`

| # | Severity | Problem |
|---|---|---|
| 1 | **Critical** | **No authorisation (IDOR).** `Miner::find($minerId)` loads *any* miner. A logged-in user changes the ID in the URL and points someone else's rigs at their own pool, so the victim's hashrate pays the attacker. This is direct theft. |
| 2 | **Critical** | **No validation.** `pool_url` and `worker` go straight to the database and from there to the miner: any scheme, an attacker host hidden behind userinfo (`stratum+tcp://real-pool.com:3333@attacker.net:3333`), CR/LF to inject extra lines into the miner config, megabyte strings, or `null`. |
| 3 | High | **No audit log.** Nobody can answer "who moved rig 14 to that pool, when, and from where?". With money involved this is needed for investigations, disputes and detecting a compromise. |
| 4 | High | **No rate limit.** A script can walk through miner IDs, or re-point a whole farm, in seconds. |
| 5 | High | **No step-up authentication.** A stolen session cookie is all it takes to redirect payouts. A change like this should require the password (or 2FA) again. |
| 6 | Medium | **Crashes on an unknown ID.** `find()` returns `null`, then `$miner->pool_url = …` throws *"Attempt to assign property on null"*, a 500 error, and a full stack trace if `APP_DEBUG` is ever on in production. |
| 7 | Medium | **Silently overwrites `worker`.** The method is called `updatePool` but also changes the worker name, which on most pools carries the payout account (`account.rig1`), so it is just as sensitive and also unvalidated and unaudited. If the field isn't sent, `$request->worker` is `null` and wipes the value (or 500s on a `NOT NULL` column). |
| 8 | Medium | **Reads raw, unvalidated input via magic properties.** `$request->pool_url` takes values from the query string as well as the body. If this route were ever registered as `GET` it would also be open to CSRF from a simple link. Only `validated()` data should reach the model, and the route must be `PUT`/`PATCH` inside the `web` (CSRF-protected) group. |
| 9 | Low | **Not atomic.** The update and its audit record (once added) must be written in one transaction, with the row locked, or concurrent changes record the wrong "old value". |
| 10 | Low | **Weak signature and response.** Untyped `$minerId`, no return type; `back()` depends on the `Referer` header and gives the user no feedback. |

## Problems in `avatar()`

| # | Severity | Problem |
|---|---|---|
| 1 | **Critical** | **Remote code execution.** The file is saved inside the web root (`public/uploads`) under the name the attacker chose. Upload `shell.php` (or `.phtml`, `.phar`, `.php5`) and request `/uploads/shell.php`: a standard Nginx `location ~ \.php$` block or Apache `mod_php` will execute it. Full server takeover. |
| 2 | **Critical** | **`.htaccess` upload (Apache).** Upload a `.htaccess` containing `AddType application/x-httpd-php .jpg` and from then on *every* `.jpg` in the folder executes as PHP. This is exactly the "PHP renamed to .jpg runs" scenario. |
| 3 | **Critical** | **Stored XSS.** An `.html` or `.svg` file with JavaScript is served from our own origin, so it can read the CSRF token, act as the victim, and change their pool URLs. |
| 4 | High | **A `.jpg` that contains PHP is still dangerous.** On Nginx with `cgi.fix_pathinfo=1`, `/uploads/avatar.jpg/x.php` makes PHP-FPM run `avatar.jpg` as a script. Any `include` of a user-influenced path (LFI) would run it too. Checking the extension alone doesn't fix this; the file must be decoded and re-encoded and kept out of the web root. |
| 5 | High | **Client-controlled file name.** Users overwrite each other's files (everyone uploads `avatar.jpg`), file names are predictable and enumerable, and original names often leak personal information. Symfony's `move()` strips directory parts, so `../` traversal is mostly neutralised, but that shouldn't be what protects us. |
| 6 | High | **No validation at all.** No type check, no size limit (fill the disk), no pixel limit (a 20,000 × 20,000 PNG "decompression bomb" exhausts memory when decoded). With no file in the request, `$file` is `null` and `->move()` throws a 500. |
| 7 | Medium | **Never linked to the user.** Nothing is saved on the user record, so nobody knows whose file is whose, and old avatars are never deleted. |
| 8 | Medium | **Privacy.** EXIF metadata is kept, so a phone photo can publish the GPS coordinates of the user's home. |
| 9 | Low | **No rate limit.** Unlimited uploads per minute. |

## Fixed version

These are the same classes the app in this repository uses. Each one is a separate file there.

### Routes: ownership, step-up auth and rate limit in front of the controller

```php
// routes/web.php
Route::middleware('auth')->group(function () {
    Route::put('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware(['password.confirm', 'throttle:pool-updates'])
        ->can('update', 'miner')              // runs before validation; non-owners get 404
        ->name('miners.pool.update');

    Route::post('/profile/avatar', [AvatarController::class, 'update'])
        ->middleware('throttle:avatar-uploads')
        ->name('avatar.update');

    Route::get('/avatars/{user}', [AvatarController::class, 'show'])->name('avatar.show');
});

// AppServiceProvider::boot()
RateLimiter::for('pool-updates', fn (Request $request) => [
    Limit::perMinute(5)->by('user:'.$request->user()?->getAuthIdentifier()),
    Limit::perMinute(20)->by('ip:'.$request->ip()),
]);
```

### Policy: only the owner, and don't confirm that the miner exists

```php
// app/Policies/MinerPolicy.php
public function update(User $user, Miner $miner): Response
{
    return $miner->user()->is($user)
        ? Response::allow()
        : Response::denyAsNotFound();
}
```

### Validation: only `pool_url`, and only a well-formed stratum URL

```php
// app/Http/Requests/UpdateMinerPoolRequest.php
public function rules(): array
{
    return ['pool_url' => ['required', 'string', new StratumUrl]];
}
```

`App\Rules\StratumUrl` accepts exactly `stratum+tcp://host:port` or `stratum+ssl://host:port`: lower-case scheme, valid hostname / IPv4 / bracketed IPv6, port 1–65535, at most 255 characters, and nothing else (no `user:pass@`, path, query, fragment, whitespace or control characters). It is covered by 36 cases in `tests/Unit/StratumUrlTest.php`.

### Controller + action: update and audit atomically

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

        $locked->poolChanges()->create([           // append-only miner_pool_changes table
            'user_id' => $actor->getKey(),
            'old_pool_url' => $oldPoolUrl,
            'new_pool_url' => $newPoolUrl,
            'ip_address' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 512),
        ]);

        return true;
    });
}
```

The worker name is no longer touched here. If it needs to be editable, it gets its own validated (`regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/`, max 64) and audited endpoint, for the reason in problem 7.

### Avatar: validate, decode, re-encode, rename, store privately, serve safely

```php
// app/Http/Requests/UpdateAvatarRequest.php
'avatar' => ['required', 'file', 'max:4096', 'mimes:jpg,jpeg,png,webp',
             'dimensions:min_width=64,min_height=64,max_width=4096,max_height=4096'],

// app/Http/Controllers/AvatarController.php
public function update(UpdateAvatarRequest $request, AvatarProcessor $processor): RedirectResponse
{
    $user = $request->user();
    $newPath = $processor->store($request->file('avatar'));   // throws ValidationException if not a real image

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
    abort_unless(is_string($path) && str_starts_with($path, 'avatars/') && $disk->exists($path), 404);

    return $disk->response($path, 'avatar.'.pathinfo($path, PATHINFO_EXTENSION), [
        'Content-Type' => AvatarProcessor::contentTypeFor($path),
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; sandbox",
    ]);
}

// app/Services/AvatarProcessor.php (abridged)
public function store(UploadedFile $file): string
{
    $info = @getimagesize($file->getRealPath());                     // 1. type from the bytes
    if ($info === false || ! isset(self::FORMATS[$info[2]])) throw $this->invalid();
    [$w, $h, $type] = $info;
    if ($w * $h > self::MAX_SOURCE_PIXELS) throw $this->invalid('…too large…');  // bomb guard

    $source = @imagecreatefromstring(file_get_contents($file->getRealPath()));  // 2. must decode
    if (! $source instanceof GdImage) throw $this->invalid();

    $ext = self::FORMATS[$type];                                     // jpg or png, chosen by us
    $bytes = $this->encode($this->squareCrop($source, $w, $h), $ext); // 3. fresh pixels, no metadata

    $path = 'avatars/'.Str::uuid().'.'.$ext;                         // 4. our name
    Storage::disk('local')->put($path, $bytes);                      // 5. storage/app/private, not public/
    return $path;
}
```

Why each step matters: `mimes` alone is fooled by four magic bytes (`\xFF\xD8\xFF\xE0<?php …` sniffs as `image/jpeg`); decoding stops that. A real JPEG with PHP appended or hidden in a comment passes decoding, but re-encoding throws the payload away. And even if something slipped through, the file is outside the web root, has a random name with our extension, and is always served as an image with `nosniff`.

### Server side: PHP only ever runs `index.php`

```nginx
location = /index.php { fastcgi_pass unix:/run/php/php8.3-fpm.sock; include fastcgi_params;
                        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name; }
location ~ \.php$     { return 404; }   # /uploads/shell.php, /avatar.jpg/x.php, …
```

plus `cgi.fix_pathinfo=0` and `security.limit_extensions = .php` (see `deploy/`).
