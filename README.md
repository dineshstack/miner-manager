# Miner Manager

A small Laravel 13 app where a logged-in user manages their own mining machines. Built for the MM International Senior Laravel Developer task.

- **Part 1:** the app (this README explains the security decisions)
- **Part 2:** code review: [`CODE_REVIEW.md`](CODE_REVIEW.md)
- **Part 3:** deployment and backups: [below](#part-3--deployment-and-backups)

## Run it

Requires PHP 8.3+ (with `gd`, `fileinfo`, `pdo_sqlite`, `mbstring`) and Composer.

```bash
./setup.sh                     # installs dependencies, prepares .env + SQLite, migrates, runs the tests
php artisan db:seed            # optional: alice@example.com and bob@example.com, password "password"
php artisan serve              # http://127.0.0.1:8000
```

Without the script: `composer install`, `cp .env.example .env`, `php artisan key:generate`, `touch database/database.sqlite`, `php artisan migrate`, `php artisan test`.

`php artisan test` runs the suite again at any time. CI runs it on PHP 8.3 and 8.4 on every push, plus a Pint style check (`.github/workflows/tests.yml`).

## Where each requirement lives

| Requirement | Implementation | Proven by |
|---|---|---|
| Register, log in, 2FA (TOTP) | Laravel Fortify: `config/fortify.php`, `app/Providers/FortifyServiceProvider.php`, `resources/views/auth/*`, `resources/views/profile/show.blade.php` | `tests/Feature/AuthenticationTest.php` |
| Add a miner (name, IP, pool URL, worker) | `MinerController@store`, `StoreMinerRequest` | `MinerOwnershipTest` |
| Change pool URL of **own** miners only | `MinerPolicy` + `->can('update', 'miner')` on the route | `MinerOwnershipTest` |
| Validate `stratum+tcp://` / `stratum+ssl://` | `app/Rules/StratumUrl.php` | `tests/Unit/StratumUrlTest.php` (36 cases), `MinerPoolUpdateTest` |
| Rate-limit the endpoint | `throttle:pool-updates` (`AppServiceProvider`) | `MinerPoolUpdateTest::test_the_pool_endpoint_is_rate_limited` |
| Audit log (user, time, old, new, IP) | `ChangeMinerPool` action → `miner_pool_changes` table | `MinerPoolUpdateTest` |
| Profile picture; a PHP file renamed to .jpg never runs | `AvatarProcessor`, `AvatarController`, `deploy/nginx.conf` | `tests/Feature/AvatarUploadTest.php` |

## Part 1 — Security decisions

### Authentication and 2FA
Fortify handles registration, login and TOTP two-factor authentication. Turning 2FA on is a three-step flow: enable, scan the QR code, then **confirm with a valid code** before it takes effect, so nobody locks themselves out with a mistyped setup. The TOTP secret and the 8 single-use recovery codes are stored encrypted with `APP_KEY`. Password attempts and 2FA attempts are each limited to 5 per minute. Turning 2FA on or off and regenerating codes all require the password again, and so does the profile page, because it shows the recovery codes.

### Miners
- **Ownership.** `MinerPolicy` lets only the owner view or change a miner, and answers everyone else with **404, not 403**, so it doesn't even confirm the ID exists. The check is route middleware, so it runs *before* validation: a non-owner never learns whether their input was valid. Listing is always `$user->miners()`. `user_id` is not mass-assignable, and miner IDs are ULIDs, not guessable sequential numbers.
- **Pool URL validation.** Only `stratum+tcp://host:port` or `stratum+ssl://host:port`. Rejected: credentials (`real-pool.com:3333@attacker.net` is a classic host-confusion trick), paths, queries, whitespace, CR/LF (config injection into the miner), invalid hosts or ports, and anything over 255 characters.
- **Step-up authentication.** Changing a pool changes who gets paid, so the pool form and endpoint require a password confirmed within the last 3 hours (`password.confirm`). A stolen session cookie alone isn't enough.
- **Rate limit.** 5 pool changes per minute per user and 20 per IP.
- **Audit log.** Every real change writes user, time, old value, new value, IP and user agent, in **the same transaction** as the update and with the miner row locked, so the "old value" is always right. The table has no foreign keys (history outlives deleted miners and users), the model refuses updates and deletes, and in production the app's DB user only gets `SELECT, INSERT` on it.

### Profile picture: why a PHP file can never run
Five independent layers in `AvatarProcessor`; any one of them alone would stop `shell.php` renamed to `shell.jpg`:

1. **Type from the bytes**, never from the name or the browser's Content-Type (`getimagesize`; `mimes` validation also sniffs content and Laravel refuses `.php`/`.phtml`/`.phar` names).
2. **Must decode as an image** with GD. Four JPEG magic bytes in front of PHP fool MIME sniffing but not a decoder.
3. **Re-encoded into a brand-new 512×512 file.** EXIF/GPS, comments and anything appended after the image data are discarded. This neutralises polyglots: real images carrying PHP.
4. **Server-chosen name**: `avatars/<uuid>.jpg|png`. The client's file name is never used.
5. **Stored outside the web root** (`storage/app/private`) and streamed by a controller with a fixed `Content-Type`, `X-Content-Type-Options: nosniff` and a sandbox CSP.

At the server level, Nginx passes only `/index.php` to PHP-FPM; every other `*.php` returns 404, and `cgi.fix_pathinfo=0` stops the `/avatar.jpg/x.php` trick. A pixel limit (4096×4096) prevents decompression bombs.

The tests use real temporary files rather than `UploadedFile::fake()`, because fake files report a MIME type based on their name, which would make `shell.jpg` look like a JPEG to the validator and test nothing.

### Tests
`php artisan test` covers: another user's miner can't be changed or viewed (404, DB untouched, no audit row); invalid input from a non-owner still gets 404; `user_id` injection is ignored; guests are redirected; every change is audited with the right IP and old/new values; unchanged saves aren't logged; only `pool_url` can change through this endpoint; 8 invalid URLs are rejected; the 6th change within a minute gets 429; a session without a recent password confirmation is redirected; audit rows can't be edited or deleted; 6 kinds of fake image (PHP as .jpg, GIF/JPEG headers + PHP, double extension, SVG, HTML) are rejected with nothing stored; a JPEG with PHP appended is re-encoded clean; the processor rejects PHP even without the validator; avatars are served with `nosniff`; registration, login, TOTP, wrong codes and single-use recovery codes all behave correctly; and the profile page needs a recent password.

## Part 3 — Deployment and backups

**Server (Ubuntu 24.04 LTS).** Create a `deploy` user with SSH keys and set `PermitRootLogin no` and `PasswordAuthentication no`; enable `unattended-upgrades`. Firewall: `ufw default deny incoming`, `ufw allow OpenSSH` (ideally only from a VPN or office IP), `ufw allow 'Nginx Full'`, `ufw enable`. MySQL listens on `127.0.0.1` only.

**Stack.** `apt install nginx mysql-server php8.3-fpm php8.3-{cli,mbstring,xml,curl,zip,gd,intl,bcmath,mysql} composer`. The app's DB user gets only what it needs, and just `SELECT, INSERT` on `miner_pool_changes`. Clone to `/var/www/miners`, owned by `deploy`; `www-data` can write only to `storage/` and `bootstrap/cache/`. Then `composer install --no-dev -o`, a `.env` (mode 640) with `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, then `php artisan key:generate`, `migrate --force` and `optimize`. Keep `APP_KEY` in the password manager too: it encrypts the 2FA secrets, so a database backup is useless for 2FA without it. If the app ever sits behind a load balancer, configure trusted proxies so the audit log records real client IPs.

**Web server and PHP.** `deploy/nginx.conf`: the web root is `public/`, only `/index.php` reaches PHP-FPM, other `*.php` and dotfiles return 404, uploads are capped at 5 MB, and security headers including HSTS are set. `deploy/php-fpm-pool.conf`: a dedicated pool with `security.limit_extensions = .php`, `cgi.fix_pathinfo=0`, `open_basedir`, and the shell functions disabled.

**SSL.** `certbot --nginx -d miners.example.com --redirect` (Let's Encrypt). Certbot's systemd timer renews the certificate automatically.

**Backups that someone with access to the web server can't read or delete.** Assume an attacker has root on the web server.

- **They can't read backups**, because `deploy/backup.sh` encrypts every backup with `age` to a **public key**. The private key is kept offline (password manager or hardware key), so nothing on the server can decrypt a backup, old or new.
- **They can't delete backups**, because uploads go to an S3 bucket (or Backblaze B2 / Wasabi) in a **separate cloud account** with Versioning and **Object Lock in compliance mode** (30 days). The server's key can only `s3:PutObject` (`deploy/s3-backup-writer-policy.json`): no list, read or delete. Under compliance mode not even the bucket owner can delete a locked version before retention ends, and an overwrite only adds a new version. A lifecycle rule expires backups after 90 days.
- **The job is isolated.** It runs nightly from a systemd timer as a separate `backup` user (not `www-data`), with a read-only MySQL user, and dumps the database with `--single-transaction` plus `storage/app/private`.
- **We know it works.** The script pings a dead-man's switch (e.g. healthchecks.io), so a missing run raises an alert within 26 hours. A restore into a staging server is tested monthly.

Without cloud storage, the same goal is met by a separate backup host that *pulls* over SSH into `borg` in append-only mode, so the web server holds no backup credentials at all.

## What I'd add next
- An allowlist of approved pool hosts per account, and an email to the owner on every pool change.
- WebAuthn passkeys (Fortify supports them) as a phishing-resistant second factor.
- Alerting when a miner's pool changes outside business hours or for many miners at once.
