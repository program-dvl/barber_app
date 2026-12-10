<?php

namespace App\Console\Commands\Billing;

use App\Domain\Billing\Services\AppSumoRedemption;
use App\Models\User;
use DomainException;
use Illuminate\Console\Command;

class IssueAppSumoCodes extends Command
{
    protected $signature = 'billing:appsumo-issue {count : Number of new unique codes} {output : New CSV filename in private app storage} {--operator= : Verified platform billing administrator email} {--force : Allow issuance in production}';

    protected $description = 'Issue a capped batch of AppSumo codes and write a private one-column CSV.';

    public function handle(AppSumoRedemption $redemption): int
    {
        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('Production issuance requires --force.');

            return self::FAILURE;
        }

        $count = filter_var($this->argument('count'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        $filename = (string) $this->argument('output');
        if ($count === false || ! preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,75}\.csv\z/', $filename)) {
            $this->error('Give a batch size of 1 to 1,000 and a simple new .csv filename.');

            return self::INVALID;
        }

        $operator = User::query()->where('email', (string) $this->option('operator'))->first();
        if (! $operator) {
            $this->error('Provide the email of the platform billing administrator running this command.');

            return self::INVALID;
        }

        $handle = null;
        $saved = false;
        try {
            $redemption->authorizeOperator($operator);
            $storage = realpath(storage_path());
            if ($storage === false) {
                throw new DomainException('The private AppSumo export directory is unavailable.');
            }

            $dir = $storage.'/app/private/appsumo';
            $path = $dir.DIRECTORY_SEPARATOR.$filename;
            if ((! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) || realpath($dir) !== $dir) {
                throw new DomainException('The private AppSumo export directory is unavailable.');
            }

            $mask = umask(0077);
            try {
                $handle = @fopen($path, 'xb');
            } finally {
                umask($mask);
            }

            if ($handle === false) {
                throw new DomainException('Choose a new filename. Existing export files are never overwritten.');
            }

            $batch = $redemption->issue($count, $operator, static function (array $codes) use ($handle): void {
                foreach ($codes as $code) {
                    if (@fputcsv($handle, [$code], escape: '') === false) {
                        throw new DomainException('The private export could not be written. No batch was issued.');
                    }
                }

                if (! @fflush($handle) || ! @fsync($handle)) {
                    throw new DomainException('The private export could not be saved. No batch was issued.');
                }
            });
            $saved = true;
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
                if (! $saved) {
                    @unlink($path);
                }
            }
        }

        $this->info("Issued {$count} codes in batch {$batch}. Private file: {$path}");

        return self::SUCCESS;
    }
}
