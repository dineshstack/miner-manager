# Miner Manager

A small Laravel 13 app for managing mining machines. You sign up, add your miners, and choose which pool each one sends its work to. I built it for the MM International Senior Laravel Developer task.

The pool URL decides who gets paid for a miner's work, so I treated changing it like changing a bank account number. Most of the design follows from that.

- Part 1, the app: the code, plus the notes below
- Part 2, the code review: [CODE_REVIEW.md](CODE_REVIEW.md)
- Part 3, deployment and backups: [at the end](#part-3-deployment-and-backups)

## Running it

You need PHP 8.3 or newer (with gd, fileinfo, pdo_sqlite and mbstring) and Composer.

```bash
./setup.sh            # composer install, .env, SQLite, migrations, then the tests
php artisan db:seed   # optional demo users: alice@example.com and bob@example.com, password "password"
php artisan serve     # http://127.0.0.1:8000
```

If you'd rather not run a script: `composer install`, `cp .env.example .env`, `php artisan key:generate`, `touch database/database.sqlite`, `php artisan migrate`, then `php artisan test`.

GitHub Actions runs the tests on PHP 8.3 and 8.4 on every push, along with `composer audit` and Pint.

## Where to find each requirement

| Requirement | Code | Tests |
|---|---|---|
| Register, log in, TOTP 2FA | Laravel Fortify: `config/fortify.php`, `FortifyServiceProvider`, `resources/views/auth`, `resources/views/profile/show.blade.php` | `AuthenticationTest` |
| Add a miner (name, IP, pool URL, worker) | `MinerController@store`, `StoreMinerRequest` | `MinerOwnershipTest` |
| Change the pool URL of your own miners only | `MinerPolicy`, applied with `->can('update', 'miner')` on the route | `MinerOwnershipTest` |
| Accept only `stratum+tcp://` and `stratum+ssl://` | `app/Rules/StratumUrl.php` | `StratumUrlTest` (36 cases), `MinerPoolUpdateTest` |
| Rate limit | `throttle:pool-updates`, defined in `AppServiceProvider` | `MinerPoolUpdateTest` |
| Audit log of every pool change | `ChangeMinerPool`, writing to `miner_pool_changes` | `MinerPoolUpdateTest` |
| Profile picture where a renamed PHP file can't run | `AvatarProcessor`, `AvatarController`, `deploy/nginx.conf` | `AvatarUploadTest` |

## How it works, and why

### Login and 2FA

Fortify does the heavy lifting; I wrote the views and the rules. 2FA only switches on after you type a valid code from your authenticator app, so a bad QR scan can't lock anyone out. The TOTP secret and the 8 recovery codes are stored encrypted with `APP_KEY`. Logins and 2FA codes are limited to 5 attempts a minute.

Turning 2FA on or off, regenerating recovery codes and opening the profile page (which shows those codes) all ask for your password again.

### Miners and pool changes

Only the owner can see or change a miner. Anyone else gets a 404 rather than a 403, so they can't even tell the miner exists. The check runs as route middleware, before validation, so a non-owner never learns whether their input was valid either. Miner IDs are ULIDs, which can't be guessed, and `user_id` can't be mass-assigned.

A pool URL has to be exactly `stratum+tcp://host:port` or `stratum+ssl://host:port`: no credentials, paths, query strings, spaces or line breaks. The credentials rule matters more than it looks. In `stratum+tcp://real-pool.com:3333@attacker.net:3333` the host is actually attacker.net.

Changing a pool also needs:

- your password from the last 3 hours (`password.confirm`), so a stolen session cookie isn't enough;
- staying under 5 changes a minute per user and 20 per IP;
- an audit row with the user, time, old URL, new URL, IP and user agent.

The audit row is written in the same transaction as the change, with the miner row locked, so the old value is always right even if two changes land at once. The table has no foreign keys, so history survives when a miner or user is deleted. The model refuses updates and deletes, and in production the app's database user only gets `SELECT` and `INSERT` on that table.

### Profile pictures

The app never keeps the file you upload. `AvatarProcessor` reads the real type from the file's bytes, decodes it with GD, crops it and saves a new 512×512 JPEG or PNG under a random name in `storage/app/private`. A PHP file renamed to `.jpg` fails at the decoding step. A real photo with PHP added to the end does decode, but the PHP doesn't survive re-encoding. EXIF data, including GPS location, goes the same way. Images over 4096×4096 are turned away before decoding, so a small file can't eat all the memory.

Avatars are served through a controller with a fixed `Content-Type`, `X-Content-Type-Options: nosniff` and a sandbox CSP. On the server, Nginx only ever hands `index.php` to PHP-FPM, and `cgi.fix_pathinfo=0` closes the old `/avatar.jpg/x.php` trick.

### Tests

There are 74. The table above shows where each requirement is tested. The avatar tests use real temporary files rather than `UploadedFile::fake()`: a fake file takes its MIME type from its name, so `shell.jpg` would pass as a JPEG and the test would prove nothing.

## Part 3: Deployment and backups

**Server.** Ubuntu 24.04, a `deploy` user with SSH keys only, root login off, and unattended security upgrades. `ufw` lets in SSH (ideally only from a VPN or office IP) and HTTP/HTTPS, and MySQL listens on localhost only. Install Nginx, PHP 8.3-FPM and MySQL, clone the app to `/var/www/miners`, and let `www-data` write only to `storage/` and `bootstrap/cache/`. The production `.env` has `APP_DEBUG=false` and secure cookies. Keep a copy of `APP_KEY` in a password manager, because the 2FA secrets can't be decrypted without it.

**Nginx, PHP and SSL.** `deploy/nginx.conf` serves `public/`, sends only `index.php` to PHP-FPM, returns 404 for any other `.php` file, blocks dotfiles and sets HSTS and the usual security headers. `deploy/php-fpm-pool.conf` gives the app its own pool with `cgi.fix_pathinfo=0` and the shell functions disabled. Certbot installs a Let's Encrypt certificate and renews it on a timer.

**Backups.** I assume an attacker can get root on the web server. Every night `deploy/backup.sh` runs as a separate `backup` user, dumps MySQL and the avatars, encrypts the archive with `age` to a public key, and uploads it to S3 in a different AWS account. The private key never touches the server, so old backups can't be read. The server's key can only `PutObject`, and Object Lock in compliance mode keeps every backup for 30 days, so nothing can be deleted or replaced. A healthchecks.io ping alerts on a missed night, and a monthly test restore into staging proves the backups actually work.

## What I'd add next

- An allowlist of approved pool hosts per account, and an email to the owner whenever a pool changes.
- Passkeys (Fortify supports them) as a second factor that can't be phished.
- Alerts when pools change outside working hours, or on many miners at once.
- Password reset and email verification, which the brief didn't ask for.
