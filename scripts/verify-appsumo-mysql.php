<?php

use App\Domain\Billing\Models\AppSumoLicense;
use App\Domain\Billing\Models\BillingPlanPrice;
use App\Domain\Billing\Models\OwnerRegistrationIntent;
use App\Domain\Billing\Services\AppSumoRedemption;
use App\Domain\Billing\Services\OwnerOnboardingService;
use App\Domain\ClientRecords\Models\Client;
use App\Domain\Communications\Data\CommunicationIntentData;
use App\Domain\Communications\Models\CommunicationMessage;
use App\Domain\Communications\Services\ClientEmailAllowance;
use App\Domain\Communications\Services\NotificationIntentService;
use App\Domain\PlatformAccess\Enums\PermissionName;
use App\Domain\PlatformAccess\Enums\PlatformRole;
use App\Domain\PlatformAccess\Models\AuditEvent;
use App\Domain\PlatformAccess\Models\Business;
use App\Domain\PlatformAccess\Services\WorkspaceAccessService;
use App\Models\User;
use Dotenv\Dotenv;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

// This script always creates a randomly named schema on localhost, then drops
// only the schema it created. It never connects to the database named in .env.
require dirname(__DIR__).'/vendor/autoload.php';
$settings = Dotenv::parse(file_get_contents(dirname(__DIR__).'/.env'));
$host = $settings['DB_HOST'] ?? '127.0.0.1';
$socket = $settings['DB_SOCKET'] ?? '';
$port = filter_var($settings['DB_PORT'] ?? 3306, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
if (($settings['APP_ENV'] ?? null) !== 'local' || ! in_array($host, ['localhost', '127.0.0.1', '::1'], true)
    || $port === false || ($socket !== '' && (! str_starts_with($socket, '/') || str_contains($socket, ';')))
    || ! extension_loaded('pcntl')) {
    fwrite(STDERR, "Use a local MySQL installation and PHP with pcntl.\n");
    exit(1);
}

$host = $host === 'localhost' && $socket === '' ? '127.0.0.1' : $host;
$username = $settings['DB_USERNAME'] ?? 'root';
$password = $settings['DB_PASSWORD'] ?? '';
$dsn = $socket !== '' ? 'mysql:unix_socket='.$socket : 'mysql:host='.$host.';port='.$port;
$connect = fn (): PDO => new PDO($dsn, $username, $password, [PDO::ATTR_TIMEOUT => 5, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$fixture = 'cd_appsumo_concurrency_'.bin2hex(random_bytes(6));
$connection = 'appsumo_concurrency';
$created = false;
$status = 0;

function demand(bool $condition, string $description): void
{
    if (! $condition) {
        throw new RuntimeException($description);
    }
}

/** @param list<callable(): string> $work @return list<string> */
function contend(array $work, string $connection): array
{
    // Disconnect before forking so child sockets and transactions are independent.
    DB::purge($connection);
    $children = [];
    foreach ($work as $callback) {
        $pipes = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        demand($pipes !== false, 'Could not create the worker barrier.');
        $pid = pcntl_fork();
        demand($pid !== -1, 'Could not fork the worker.');
        if ($pid === 0) {
            fclose($pipes[0]);
            foreach ($children as $child) {
                fclose($child['pipe']);
            }
            fread($pipes[1], 1);
            try {
                $result = $callback();
            } catch (Throwable $e) {
                $result = 'error: '.$e::class.' '.$e->getMessage();
            }
            DB::purge($connection);
            fwrite($pipes[1], $result);
            fclose($pipes[1]);
            exit(0);
        }
        fclose($pipes[1]);
        stream_set_timeout($pipes[0], 15);
        $children[] = ['pipe' => $pipes[0], 'pid' => $pid];
    }

    foreach ($children as $child) {
        fwrite($child['pipe'], 'G');
    }
    $results = [];
    foreach ($children as $child) {
        $result = stream_get_contents($child['pipe']);
        $timedOut = stream_get_meta_data($child['pipe'])['timed_out'];
        fclose($child['pipe']);
        if ($timedOut) {
            posix_kill($child['pid'], SIGTERM);
        }
        pcntl_waitpid($child['pid'], $childStatus);
        $results[] = $timedOut ? 'error: worker timed out' : $result;
    }

    sort($results);

    return $results;
}

try {
    $admin = $connect();
    demand($admin->query('SELECT DATABASE()')->fetchColumn() === null, 'A schema was unexpectedly selected.');
    $version = (string) $admin->query('SELECT VERSION()')->fetchColumn();
    $admin->exec("CREATE DATABASE `{$fixture}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    $admin = null;

    // Set these before Laravel resolves the registrar. Runtime overrides alone
    // leave its already-initialized store pointed at the app's normal cache.
    foreach ([
        'APP_ENV' => 'testing', 'APP_CONFIG_CACHE' => sys_get_temp_dir().'/'.$fixture.'-config.php',
        'DB_CONNECTION' => 'mysql', 'DATABASE_URL' => '', 'DB_DATABASE' => $fixture,
        'DB_HOST' => $host, 'DB_PORT' => (string) $port, 'DB_SOCKET' => $socket, 'DB_USERNAME' => $username, 'DB_PASSWORD' => $password,
        'CACHE_STORE' => 'array', 'CACHE_PREFIX' => $fixture, 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
        'COMMUNICATIONS_LIVE_SEND_ENABLED' => 'false',
    ] as $key => $value) {
        $_SERVER[$key] = $_ENV[$key] = $value;
    }
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    config([
        'database.default' => $connection,
        'database.connections.'.$connection => [
            'driver' => 'mysql', 'host' => $host, 'port' => $port, 'unix_socket' => $socket,
            'database' => $fixture, 'username' => $username, 'password' => $password,
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true,
        ],
        'cache.default' => 'array', 'queue.default' => 'sync', 'mail.default' => 'array',
        'permission.cache.store' => 'array', 'permission.cache.key' => $fixture,
        'communications.live_send_enabled' => false, 'communications.dispatch_operational_events_immediately' => false,
        'marketplace-growth.enabled' => false,
        'billing.appsumo.redemption_enabled' => true, 'billing.appsumo.max_issued_codes' => 10,
        'billing.appsumo.monthly_client_emails' => 1,
    ]);
    $registrar = app(PermissionRegistrar::class);
    $registrar->initializeCache();
    $registrar->clearPermissionsCollection();
    DB::setDefaultConnection($connection);
    demand(DB::connection()->getName() === $connection && DB::selectOne('SELECT DATABASE() AS name')->name === $fixture, 'The database connection was not isolated.');
    demand(Artisan::call('migrate', ['--database' => $connection, '--force' => true]) === 0, 'Fresh schema migrations failed.');
    echo "MySQL {$version}. Migrated the isolated {$fixture} schema.\n";

    $operator = User::factory()->create(['email' => 'appsumo-operator@example.test']);
    $operator->platformRoleAssignments()->create(['role' => PlatformRole::Administrator, 'reason' => 'Isolated MySQL fixture.']);
    $redemption = app(AppSumoRedemption::class);
    $redemption->issue(3, $operator, static function (array $codes) use (&$digests, $redemption): void {
        $digests = array_map($redemption->codeFingerprint(...), $codes);
    });

    $makeAttempt = function (string $digest, int $index): Closure {
        $user = User::factory()->create(['email' => 'appsumo-owner-'.$index.'@example.test']);
        OwnerRegistrationIntent::query()->create([
            'user_id' => $user->id, 'business_name' => 'Fictional MySQL Shop '.$index,
            'appsumo_code_digest' => $digest, 'status' => 'pending',
        ]);

        return static function () use ($user): string {
            try {
                return DB::transaction(static function () use ($user): string {
                    app(OwnerOnboardingService::class)->complete($user);
                    usleep(150_000);

                    return 'activated';
                }, 3);
            } catch (ValidationException $e) {
                demand(isset($e->errors()['appsumo_code']), 'Unexpected activation validation.');

                return 'denied';
            }
        };
    };

    $results = contend([$makeAttempt($digests[0], 1), $makeAttempt($digests[0], 2)], $connection);
    demand($results === ['activated', 'denied'], 'Parallel redemption: '.json_encode($results));
    demand(Business::query()->count() === 1 && OwnerRegistrationIntent::query()->whereNotNull('business_id')->count() === 1, 'Losing redemption left a workspace behind.');
    demand(AuditEvent::query()->where('action', 'billing.appsumo.claimed')->count() === 1, 'Parallel redemption produced duplicate claim evidence.');
    echo "Parallel verified-owner redemption created exactly one business and rolled back the other.\n";

    $cacheReader = 'appsumo_permission_cache_reader';
    config(['database.connections.'.$cacheReader => config('database.connections.'.$connection)]);
    $owner = User::factory()->create(['email' => 'cache-race-owner@example.test']);
    OwnerRegistrationIntent::query()->create([
        'user_id' => $owner->id, 'business_name' => 'Fictional cache race shop',
        'appsumo_code_digest' => $digests[2], 'status' => 'pending',
    ]);
    $cacheBusiness = DB::transaction(static function () use ($owner, $registrar, $connection, $cacheReader): Business {
        $business = app(OwnerOnboardingService::class)->complete($owner);
        DB::setDefaultConnection($cacheReader);
        try {
            $registrar->clearPermissionsCollection();
            $permission = $registrar->getPermissions(['name' => PermissionName::BillingManage->value], true)->sole();
            demand(! $permission->roles->contains('business_id', $business->id), 'The cache reader observed an uncommitted new role.');
        } finally {
            DB::purge($cacheReader);
            DB::setDefaultConnection($connection);
        }

        return $business;
    });
    $registrar->clearPermissionsCollection();
    $ownerAccess = app(WorkspaceAccessService::class)->decide($cacheBusiness, $owner->memberships()->sole(), 'subscription-billing');
    demand($ownerAccess['allowed'], 'A reader repopulating the old permission graph during signup prevented access after commit.');
    echo "The newly committed owner could open billing after another connection cached the pre-commit role graph.\n";

    $refund = static function (string $digest) use ($operator): string {
        return DB::transaction(static function () use ($digest, $operator): string {
            $result = app(AppSumoRedemption::class)->reconcileRefunds([$digest], 'mysql-synthetic-report', $operator, true);
            usleep(150_000);

            return $result['new'] ? 'refunded' : 'already-refunded';
        }, 3);
    };

    $license = AppSumoLicense::query()->where('code_digest', $digests[0])->firstOrFail();
    $business = $license->business;
    $client = Client::factory()->create(['business_id' => $business->id, 'email' => 'appsumo-client@example.test']);
    $emailWorkers = [];
    for ($i = 0; $i < 2; $i++) {
        $intent = app(NotificationIntentService::class)->create(new CommunicationIntentData(
            $business->id, 'appsumo-mysql-email-'.$i, 'appointment.pending', 'booking_pending', 'transactional', 'contract_performance',
            'en-CA', 'America/Toronto', now()->toImmutable(), ['email' => $client->email],
            ['client_name' => $client->name, 'business_name' => $business->name, 'booking_reference' => 'BK-MYSQL', 'appointment_date' => '12 December', 'appointment_time' => '14:30'],
            $client->id,
        ), false);
        $messageId = $intent->messages->sole()->id;
        $emailWorkers[] = static function () use ($messageId, $license): string {
            return DB::transaction(static function () use ($messageId, $license): string {
                $message = CommunicationMessage::query()->lockForUpdate()->findOrFail($messageId);
                $reserved = app(ClientEmailAllowance::class)->reserve($license, $message);
                usleep(150_000);

                return $reserved ? 'reserved' : 'full';
            }, 3);
        };
    }
    $results = contend($emailWorkers, $connection);
    demand($results === ['full', 'reserved'] && DB::table('appsumo_client_email_usage')->count() === 1, 'Parallel final email reservation: '.json_encode($results));
    echo "Parallel client email reservations respected the final allowance and recorded one use.\n";

    $migration = '2026_12_10_235900_create_appsumo_client_email_usage';
    $schema = DB::connection()->getSchemaBuilder();
    $schema->table('appsumo_client_email_usage', function (Blueprint $table): void {
        $table->index('appsumo_license_id', 'qa_license_fk_lookup');
    });
    $schema->table('appsumo_client_email_usage', fn (Blueprint $table) => $table->dropIndex('appsumo_usage_license_month'));
    DB::table('migrations')->where('migration', $migration)->delete();
    demand(Artisan::call('migrate', ['--database' => $connection, '--force' => true]) === 0
        && $schema->hasIndex('appsumo_client_email_usage', ['appsumo_license_id', 'month_started_on'])
        && DB::table('appsumo_client_email_usage')->count() === 1, 'Partial migration recovery failed.');
    echo "Migration recovered the missing index in place and preserved recorded email usage.\n";

    $subscription = $business->subscription()->firstOrFail();
    $price = BillingPlanPrice::query()->create([
        'billing_plan_id' => $subscription->billing_plan_id, 'provider' => 'stripe', 'provider_price_id' => 'price_mysql_qa_only',
        'billing_interval' => 'monthly', 'currency' => 'USD', 'amount_minor' => 2900, 'effective_from' => '2024-01-01 00:00:00',
    ]);
    $subscription->update([
        'billing_plan_price_id' => $price->id, 'provider' => 'stripe', 'provider_subscription_id' => 'sub_mysql_qa_only',
        'status' => 'active', 'restriction_level' => 'none', 'current_period_ends_at' => now()->addMonth(),
    ]);
    $stripeState = $subscription->refresh()->getRawOriginal();

    $results = contend([fn () => $refund($digests[0]), fn () => $refund($digests[0])], $connection);
    demand($results === ['already-refunded', 'refunded'] && $license->fresh()->revoked_at !== null, 'Parallel refund: '.json_encode($results));
    demand($business->subscription()->firstOrFail()->getRawOriginal() === $stripeState, 'A refund modified the recurring billing record.');
    demand(AuditEvent::query()->where('action', 'billing.appsumo.refunded')->count() === 1, 'Parallel refund produced duplicate evidence.');
    echo "Parallel refund imports revoked once and preserved recurring billing data.\n";

    $results = contend([fn () => $refund($digests[1]), $makeAttempt($digests[1], 3)], $connection);
    if (in_array('activated', $results, true) && str_contains(implode(' ', $results), 'Run the same report again')) {
        $results = ['activated', $refund($digests[1])];
    }
    demand(in_array($results, [['activated', 'refunded'], ['denied', 'refunded']], true)
        && AppSumoLicense::query()->where('code_digest', $digests[1])->whereNotNull('revoked_at')->exists(), 'Crossing redemption/refund: '.json_encode($results));
    echo "Crossing refund and redemption left a terminal refund, with the same-report retry when needed.\n";

    config(['billing.appsumo.max_issued_codes' => 4]);
    $issue = static function () use ($operator): string {
        try {
            app(AppSumoRedemption::class)->issue(1, $operator, static fn () => usleep(150_000));

            return 'issued';
        } catch (DomainException $e) {
            demand(str_contains($e->getMessage(), 'approved total code inventory'), 'Unexpected issuance rejection.');

            return 'full';
        }
    };
    $results = contend([$issue, $issue], $connection);
    demand($results === ['full', 'issued'] && AppSumoLicense::query()->count() === 4, 'Parallel issuance: '.json_encode($results));
    echo "Parallel operations issued only the final permitted code.\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e::class.': '.$e->getMessage().PHP_EOL);
    $status = 1;
} finally {
    if ($created) {
        $connect()->exec("DROP DATABASE `{$fixture}`");
        echo "Dropped the isolated fixture schema.\n";
    }
}

exit($status);
