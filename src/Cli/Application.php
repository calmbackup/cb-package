<?php

namespace CalmBackup\Backup\Cli;

use CalmBackup\Backup\Version;
use Symfony\Component\Console\Application as BaseApplication;

class Application extends BaseApplication
{
    public function __construct()
    {
        parent::__construct('CalmBackup', Version::CURRENT);

        $this->add(new InitCommand());
        $this->add(new RunCommand());
        $this->add(new ListCommand());
        $this->add(new RestoreCommand());
        $this->add(new StatusCommand());
    }
}
