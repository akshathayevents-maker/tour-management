<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Tests\TestCase;

/** The go-live check and the nightly jobs the live server relies on. */
class GoLiveReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_unsafe_settings_fail_the_check(): void
    {
        config(['app.debug' => true, 'app.url' => 'http://example.test', 'mail.default' => 'log', 'backup.backup.password' => null]);

        $this->artisan('app:go-live-check')
            ->expectsOutputToContain('Debug mode is off')
            ->expectsOutputToContain('must be fixed before real customers use this server')
            ->assertFailed();
    }

    public function test_the_nightly_jobs_are_scheduled(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command)->join("\n");

        foreach (['backup:clean', 'backup:run', 'backup:monitor', 'documents:prune'] as $command) {
            $this->assertStringContainsString($command, $commands);
        }
    }

    public function test_backups_take_the_database_and_trip_files_but_not_the_env_file(): void
    {
        $include = config('backup.backup.source.files.include');

        $this->assertContains(storage_path('app/private'), $include);
        $this->assertNotContains(base_path(), $include);
        $this->assertSame([config('database.default')], config('backup.backup.source.databases'));
        $this->assertSame([], config('backup.notifications.notifications')[BackupWasSuccessfulNotification::class]);
    }
}
