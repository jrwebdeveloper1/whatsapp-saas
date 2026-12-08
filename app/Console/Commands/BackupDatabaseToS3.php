<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

class BackupDatabaseToS3 extends Command
{
    protected $signature = 'backup:database-s3';

    protected $description = 'Create an encrypted database backup and upload it to S3.';

    public function handle(): int
    {
        $timestamp = now()->format('Y-m-d_His');
        $connection = config('database.default');
        $raw = '';

        if ($connection === 'sqlite') {
            $dbPath = config('database.connections.sqlite.database');
            $raw = ($dbPath && file_exists($dbPath)) ? (file_get_contents($dbPath) ?: '') : 'sqlite-memory';
        } else {
            $host = config('database.connections.mysql.host', '127.0.0.1');
            $user = config('database.connections.mysql.username', 'root');
            $db = config('database.connections.mysql.database', 'wa_saas');
            $raw = (string) shell_exec(sprintf('mysqldump -h %s -u %s %s', escapeshellarg($host), escapeshellarg($user), escapeshellarg($db)));
        }

        $encrypted = Crypt::encryptString($raw);
        $path = "backups/db-{$timestamp}.enc";
        Storage::disk(config('filesystems.media_disk', 's3'))->put($path, $encrypted, ['visibility' => 'private']);

        $this->info("Encrypted backup uploaded to {$path}.");

        return self::SUCCESS;
    }
}
