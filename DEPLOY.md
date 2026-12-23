# Putting the app on a live server

This guide is for whoever sets up the server. It assumes an Ubuntu server with
shell access. Commands run from the app folder (for example `/var/www/tour-management`)
unless stated otherwise.

## 1. What the server needs

- PHP 8.3 with these extensions: pgsql, mbstring, xml, curl, zip, bcmath, intl, fileinfo, openssl
- PostgreSQL 14 or newer, plus `pg_dump` (used by the backups)
- Composer 2 and Node 20 (only needed to build the app)
- nginx (or Apache) with HTTPS
- Supervisor (or systemd) to keep the background worker running

In `php.ini` (both the FPM and CLI copies), let 10 MB trip files through:

```ini
upload_max_filesize = 12M
post_max_size = 13M
memory_limit = 256M
```

In nginx, add `client_max_body_size 13m;` to the site.

## 2. First install

```bash
git clone https://github.com/akshathayevents-maker/tour-management.git /var/www/tour-management
cd /var/www/tour-management
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env
php artisan key:generate
```

Edit `.env`. These settings matter:

| Setting | Value |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://your-domain` |
| `DB_*` | the PostgreSQL database and user |
| `SESSION_DRIVER` | `database` |
| `SESSION_SECURE_COOKIE` | `true` |
| `QUEUE_CONNECTION` | `database` |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | your mail account (Brevo SMTP: `smtp-relay.brevo.com`, port `587`) |
| `LOG_LEVEL` | `warning` |
| `BACKUP_ARCHIVE_PASSWORD` | a long random password, also kept somewhere safe outside the server |
| `BACKUP_NOTIFY_EMAIL` | who is told when a backup fails |
| `BACKUP_DISKS` | `backups,s3` once an off-site disk is set up (see section 5) |

**Keep `APP_KEY` safe somewhere outside the server**, for example in a password
manager. Trip files (ID proofs, tickets) are encrypted with it. Without that
key a restored backup cannot open them. Never change it on a running server.

Then:

```bash
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache
```

## 3. HTTPS

With nginx and Let's Encrypt:

```bash
sudo apt install certbot python3-certbot-nginx
sudo certbot --nginx -d your-domain
```

Point the nginx site's `root` at the app's `public` folder.

## 4. Background work

The scheduler runs nightly backups, removes old backups and deletes expired
trip files. Add this line to the crontab of `www-data` (`sudo crontab -u www-data -e`):

```cron
* * * * * cd /var/www/tour-management && php artisan schedule:run >> /dev/null 2>&1
```

The queue worker sends queued mail. Supervisor config, `/etc/supervisor/conf.d/tour-worker.conf`:

```ini
[program:tour-worker]
command=php /var/www/tour-management/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/var/www/tour-management/storage/logs/worker.log
```

Then run `sudo supervisorctl reread && sudo supervisorctl update`.

## 5. Backups

Every night at 01:30 the database and the trip files are zipped, protected
with `BACKUP_ARCHIVE_PASSWORD`, and saved to the `backups` disk
(`storage/app/backups`). Daily backups are kept for 14 days, then weekly and
monthly ones. At 09:00 a check mails `BACKUP_NOTIFY_EMAIL` if last night's
backup is missing.

**Keep a copy off the server.** Add an `s3` disk (AWS, DigitalOcean Spaces,
Backblaze or similar) with the `AWS_*` settings, install the driver with
`composer require league/flysystem-aws-s3-v3`, and set `BACKUP_DISKS=backups,s3`.

Run one backup by hand straight after setting up, and check that a zip appears:

```bash
php artisan backup:run
php artisan backup:list
```

### Restoring

1. Copy the backup zip to the server and open it with the archive password.
   The zip uses AES encryption, which plain `unzip` cannot open, so use 7-Zip:
   `sudo apt install p7zip-full`, then
   `7z x -p"<archive password>" 2026-12-22-01-30-00.zip -o/tmp/restore`
2. Put the database back. This replaces everything in it:
   `psql -U <db user> -d <db name> -f /tmp/restore/db-dumps/postgresql-<db name>.sql`
   (the safest way is into a new, empty database, then point `DB_DATABASE` at it)
3. Put the trip files back:
   `rsync -a /tmp/restore/<path>/storage/app/private/ storage/app/private/`
4. Make sure `.env` has the **same `APP_KEY`** as before, then run `php artisan config:cache`.
5. Delete `/tmp/restore`.

Practise a restore on a spare server once before going live.

## 6. Before opening to companies

```bash
php artisan app:go-live-check
```

Fix every line marked FAIL. WARN lines are worth fixing soon. Run the check
again after any settings change.

Ask every company admin to switch on two-step login under **My account**
(bottom-left menu).

## 7. Updating to a new version

```bash
cd /var/www/tour-management
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
php artisan up
```

Take a backup first (`php artisan backup:run`) when the update changes the database.
