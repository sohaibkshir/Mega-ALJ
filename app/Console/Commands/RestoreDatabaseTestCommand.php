<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class RestoreDatabaseTestCommand extends Command
{
    protected $signature = 'app:backup-verify {file?}';

    protected $description = 'Verify and test-decrypt an encrypted database backup without overwriting live data';

    public function handle(): int
    {
        $file = $this->argument('file');

        if (! $file) {
            $dir = (string) config('backup.path');
            if (! File::isDirectory($dir)) {
                $this->error('Backup directory does not exist.');

                return self::FAILURE;
            }
            $files = collect(File::files($dir))
                ->filter(fn ($f) => $f->getExtension() === 'enc')
                ->sortByDesc(fn ($f) => $f->getMTime());

            $file = $files->first()?->getPathname();
        }

        if (! $file || ! File::exists($file)) {
            $this->error('Backup file not found.');

            return self::FAILURE;
        }

        $payload = File::get($file);
        if (strlen($payload) < 48) {
            $this->error('Backup file is corrupted (too small).');

            return self::FAILURE;
        }

        $key = $this->resolveKey();
        $hmac = substr($payload, 0, 32);
        $iv = substr($payload, 32, 16);
        $cipher = substr($payload, 48);

        if (! hash_equals($hmac, hash_hmac('sha256', $iv.$cipher, $key, true))) {
            $this->error('Backup HMAC verification failed.');

            return self::FAILURE;
        }

        $compressed = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($compressed === false) {
            $this->error('Backup decryption failed.');

            return self::FAILURE;
        }

        $raw = @gzdecode($compressed);
        if ($raw === false || ! str_starts_with($raw, 'SQLite format 3')) {
            $this->error('Backup payload integrity check failed.');

            return self::FAILURE;
        }

        $this->info('Backup verified successfully: '.basename($file).' ('.strlen($raw).' bytes)');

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
}
