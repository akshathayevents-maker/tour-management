<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Run on the live server before opening it to companies, and after each
 * settings change. Anything marked FAIL puts customer data at risk;
 * WARN is worth fixing soon. Exits with 1 when anything fails.
 */
class GoLiveCheck extends Command
{
    protected $signature = 'app:go-live-check';

    protected $description = 'Check that the server settings are safe for real customers';

    /** @var array<int, array{string, string, string}> */
    private array $rows = [];

    public function handle(): int
    {
        $url = (string) config('app.url');
        $https = str_starts_with($url, 'https://');

        $this->check(app()->environment('production'), 'APP_ENV is production', 'Set APP_ENV=production.');
        $this->check(! config('app.debug'), 'Debug mode is off', 'Set APP_DEBUG=false: debug pages show passwords and customer data to anyone.');
        $this->check($https, 'APP_URL uses https', 'Set APP_URL to the https:// address. Links sent to customers use it.');
        $this->check(strlen((string) config('app.key')) >= 32, 'APP_KEY is set', 'Run php artisan key:generate once, then keep the key safe: trip files are encrypted with it.');
        $this->check(! $https || config('session.secure'), 'Login cookie only travels over https', 'Set SESSION_SECURE_COOKIE=true.', warnOnly: ! $https);
        $this->check(! in_array(config('mail.default'), ['log', 'array'], true), 'Mail is really sent', 'Set MAIL_MAILER (e.g. smtp with Brevo): password resets go nowhere now.');
        $this->check(config('queue.default') !== 'sync', 'Background jobs run in a queue', 'Set QUEUE_CONNECTION=database and run php artisan queue:work under a process manager.', warnOnly: true);
        $this->check($this->logLevel() !== 'debug', 'Logs are not at debug level', 'Set LOG_LEVEL=warning so logs stay small and hold no request details.', warnOnly: true);

        $upload = $this->bytes((string) ini_get('upload_max_filesize'));
        $post = $this->bytes((string) ini_get('post_max_size'));
        $this->check($upload >= 11 * 1048576 && $post >= 12 * 1048576, 'PHP accepts 10 MB trip files',
            'In php.ini set upload_max_filesize=12M and post_max_size=13M (now '.ini_get('upload_max_filesize').' and '.ini_get('post_max_size').').');

        $this->check(filled(config('backup.backup.password')), 'Backups are password-protected', 'Set BACKUP_ARCHIVE_PASSWORD: backups hold every customer\'s data.');
        $disks = (array) config('backup.backup.destination.disks');
        $offsite = collect($disks)->contains(fn ($disk) => config("filesystems.disks.{$disk}.driver") !== 'local');
        $this->check($offsite, 'A backup copy leaves this server', 'Add an off-site disk such as s3 to BACKUP_DISKS, so a dead server does not take the backups with it.', warnOnly: true);
        $notify = (string) config('backup.notifications.mail.to');
        $this->check(filled($notify) && ! str_ends_with($notify, '@example.com'), 'Someone is told when a backup fails', 'Set BACKUP_NOTIFY_EMAIL.', warnOnly: true);

        try {
            DB::connection()->getPdo();
            $this->check(true, 'Database connects', '');
        } catch (Throwable) {
            $this->check(false, 'Database connects', 'Check the DB_* settings.');
        }

        $this->check($this->writable(), 'Trip files can be saved', 'Make storage/app/private writable by the web server user.');
        $this->check(is_file(public_path('build/manifest.json')), 'Screens are built', 'Run npm ci && npm run build.');
        $this->check(app()->configurationIsCached(), 'Settings are cached', 'Run php artisan config:cache (and route:cache, view:cache) after each deploy.', warnOnly: true);

        $this->table(['', 'Check', 'What to do'], $this->rows);
        $failed = collect($this->rows)->where(0, 'FAIL')->count();
        $warned = collect($this->rows)->where(0, 'WARN')->count();

        if ($failed) {
            $this->error("{$failed} ".str('setting')->plural($failed).' must be fixed before real customers use this server.');

            return self::FAILURE;
        }

        $this->info($warned ? "Safe to go live. {$warned} ".str('thing')->plural($warned).' worth fixing soon.' : 'Everything checked is ready.');

        return self::SUCCESS;
    }

    private function check(bool $ok, string $what, string $fix, bool $warnOnly = false): void
    {
        $this->rows[] = [$ok ? 'OK' : ($warnOnly ? 'WARN' : 'FAIL'), $what, $ok ? '' : $fix];
    }

    /** The level of the default log channel, or of the first channel in a stack. */
    private function logLevel(): string
    {
        $channel = config('logging.default');

        if (config("logging.channels.{$channel}.driver") === 'stack') {
            $channel = config("logging.channels.{$channel}.channels.0");
        }

        return (string) config("logging.channels.{$channel}.level", 'debug');
    }

    private function writable(): bool
    {
        try {
            $disk = Storage::disk('local');
            $probe = 'go-live-check-'.bin2hex(random_bytes(4));
            $saved = $disk->put($probe, 'ok');
            $disk->delete($probe);

            return (bool) $saved;
        } catch (Throwable) {
            return false;
        }
    }

    private function bytes(string $value): int
    {
        $number = (int) $value;

        return match (strtolower(substr(trim($value), -1))) {
            'g' => $number * 1073741824,
            'm' => $number * 1048576,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
