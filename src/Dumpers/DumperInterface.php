<?php

namespace CalmBackup\Backup\Dumpers;

interface DumperInterface
{
    public function dump(string $outputPath): void;
    public function verify(string $dumpPath): bool;
    public function restore(string $dumpPath): void;
    public function filename(): string;
}
