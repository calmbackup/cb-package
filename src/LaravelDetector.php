<?php

namespace CalmBackup\Backup;

class LaravelDetector
{
    public static function isLaravel(): bool
    {
        return function_exists('app') && class_exists(\Illuminate\Foundation\Application::class);
    }
}
