<?php

namespace App\Console\Commands\Billing;

use App\Domain\Billing\Services\AppSumoRedemption;
use App\Models\User;
use DomainException;
use Illuminate\Console\Command;

class ReconcileAppSumoRefunds extends Command
{
    protected $signature = 'billing:appsumo-refunds {csv : Official refunded-codes export from the Partner Portal} {--column=Code : Header of the column containing codes} {--reference= : AppSumo report date or reference to record in the audit log} {--operator= : Verified platform billing administrator email} {--apply : Revoke the matched codes after reviewing a preview} {--force : Allow applying refunds in production}';

    protected $description = 'Preview or apply a trusted AppSumo refund export without changing Stripe subscriptions.';

    public function handle(AppSumoRedemption $redemption): int
    {
        $apply = (bool) $this->option('apply');
        if ($apply && app()->isProduction() && ! $this->option('force')) {
            $this->error('Applying production refunds requires --force.');

            return self::FAILURE;
        }

        $operator = User::query()->where('email', (string) $this->option('operator'))->first();
        if (! $operator) {
            $this->error('Provide the email of the platform billing administrator running this command.');

            return self::INVALID;
        }

        try {
            $redemption->authorizeOperator($operator);
            $fingerprints = $this->readReport((string) $this->argument('csv'), (string) $this->option('column'), $redemption);
            $totals = $redemption->reconcileRefunds($fingerprints, (string) $this->option('reference'), $operator, $apply);
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $verb = $apply ? 'Revoked' : 'Would revoke';
        $this->info("{$verb} {$totals['new']} licenses. {$totals['already_revoked']} already revoked.");
        if (! $apply) {
            $this->info('Preview only. After verifying the Partner Portal report, repeat with --apply.');
        }

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function readReport(string $path, string $column, AppSumoRedemption $redemption): array
    {
        if (! is_file($path) || ($size = @filesize($path)) === false || $size > 1024 * 1024 || ! ($handle = @fopen($path, 'rb'))) {
            throw new DomainException('Provide a readable AppSumo refund CSV smaller than 1 MB.');
        }

        try {
            $header = fgetcsv($handle, escape: '') ?: [];
            $header = array_map(static fn (?string $name): string => strtolower(trim(preg_replace('/\A\xEF\xBB\xBF/', '', $name ?? ''))), $header);
            $column = strtolower(trim($column));
            $matches = array_keys($header, $column, true);
            if ($column === '' || count($matches) !== 1) {
                throw new DomainException('The report must contain one matching code column. Check the CSV header and --column.');
            }

            $fingerprints = [];
            $line = 1;
            while (($row = fgetcsv($handle, escape: '')) !== false) {
                $line++;
                if ($row === [null]) {
                    continue;
                }
                if ($line > 1001 || count($row) !== count($header) || ($fingerprint = $redemption->codeFingerprint($row[$matches[0]] ?? '')) === null) {
                    throw new DomainException("The refund report has an invalid row at row {$line}. No changes were made.");
                }
                $fingerprints[] = $fingerprint;
            }

            return $fingerprints;
        } finally {
            fclose($handle);
        }
    }
}
