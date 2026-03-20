<?php

namespace CalmBackup\Backup\Laravel\Commands;

use Illuminate\Console\Command;

class BackupCommand extends Command
{
    protected $signature = 'backup';

    protected $description = 'Alias for backup:run';

    public function handle(): int
    {
        return $this->call('backup:run');
    }
}
