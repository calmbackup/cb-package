<?php

namespace CalmBackup\Backup\Laravel;

use CalmBackup\Backup\Laravel\Commands\BackupCommand;
use CalmBackup\Backup\Laravel\Commands\BackupInstallCommand;
use CalmBackup\Backup\Laravel\Commands\BackupListCommand;
use CalmBackup\Backup\Laravel\Commands\BackupRestoreCommand;
use CalmBackup\Backup\Laravel\Commands\BackupRunCommand;
use CalmBackup\Backup\Laravel\Commands\BackupStatusCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class BackupServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/backup.php', 'backup');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/backup.php' => config_path('backup.php'),
            ], 'calmbackup-config');

            $this->commands([
                BackupCommand::class,
                BackupRunCommand::class,
                BackupInstallCommand::class,
                BackupListCommand::class,
                BackupRestoreCommand::class,
                BackupStatusCommand::class,
            ]);
        }

        $this->app->afterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('backup:run')->dailyAt('02:00');
        });
    }
}
