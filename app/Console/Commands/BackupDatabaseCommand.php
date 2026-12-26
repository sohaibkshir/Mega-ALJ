<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'app:backup-db';

    protected $description = 'Create a compressed and encrypted database backup';

    public function handle(AuditLogger $auditLogger): int
    {
        $backupDir = (string) config('backup.path');
        File::ensureDirectoryExists($backupDir);

        $connection = config('database.default');
        $dbConfig = config("database.connections.{$connection}");

        if ($connection === 'sqlite') {
            $dbPath = $dbConfig['database'] ?? '';
            if (! $dbPath || $dbPath === ':memory:' || ! File::exists($dbPath)) {
                $this->error('SQLite database file not found.');

                return self::FAILURE;
            }
            $raw = File::get($dbPath);
        } else {
            $this->error("Unsupported connection for automated file backup: {$connection}");

            return self::FAILURE;
        }

        $compressed = gzencode($raw, 9);
        $key = $this->resolveKey();
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($compressed, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        $hmac = hash_hmac('sha256', $iv.$cipher, $key, true);
        $payload = $hmac.$iv.$cipher;

        $filename = 'backup-'.now()->format('Ymd-His').'.enc';
        $fullPath = rtrim($backupDir, '/\\').DIRECTORY_SEPARATOR.$filename;
        File::put($fullPath, $payload);

        $this->pruneOldBackups($backupDir, (int) config('backup.retention_days', 30));

        $auditLogger->log('backup.created', newValues: ['file' => $filename, 'size' => strlen($payload)]);
        $this->info("Backup created: {$fullPath}");

        return self::SUCCESS;
    }

    private function resolveKey(): string
    {
        $rawKey = (string) (config('backup.encryption_key') ?: config('app.key'));
        if (Str::startsWith($rawKey, 'base64:')) {
            $decoded = base64_decode(substr($rawKey, 7), true);
            if ($decoded !== false) {
                return hash('sha256', $decoded, true);
            }
        }

        return hash('sha256', $rawKey, true);
    }

    private function pruneOldBackups(string $dir, int $retentionDays): void
    {
        $cutoff = now()->subDays($retentionDays)->getTimestamp();
        foreach (File::files($dir) as $file) {
            if ($file->getExtension() === 'enc' && $file->getMTime() < $cutoff) {
                File::delete($file->getPathname());
            }
        }
    }
}
