<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Console;

use ErgiAliko\PowerSync\Auth\KeyStore;
use Illuminate\Console\Command;

class KeysCommand extends Command
{
    protected $signature = 'powersync:keys {--force : Replace the existing key}';

    protected $description = 'Create the RSA key used to sign PowerSync tokens';

    public function handle(KeyStore $keys): int
    {
        if (filled(config('powersync.private_key'))) {
            $this->error('POWERSYNC_PRIVATE_KEY is set, so a key file would not be used.');

            return self::FAILURE;
        }

        $path = $keys->path();

        if (is_file($path) && ! $this->option('force')) {
            $this->error("A key already exists at {$path}. Use --force to replace it: current tokens stop working.");

            return self::FAILURE;
        }

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);

        if ($key === false || ! openssl_pkey_export($key, $pem)) {
            $this->error('OpenSSL could not create a key: '.openssl_error_string());

            return self::FAILURE;
        }

        // Owner-only from the moment the file exists.
        $umask = umask(0077);

        try {
            $written = file_put_contents($path, $pem);
        } finally {
            umask($umask);
        }

        if ($written === false) {
            $this->error("Could not write {$path}.");

            return self::FAILURE;
        }

        chmod($path, 0600);

        $this->info("Private key written to {$path}. Keep it out of git.");

        return self::SUCCESS;
    }
}
