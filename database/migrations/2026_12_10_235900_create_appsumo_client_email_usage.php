<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = 'appsumo_client_email_usage';
        if (! Schema::hasTable($tableName)) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->foreignId('appsumo_license_id');
                $table->foreignId('communication_message_id');
                $table->date('month_started_on');
                $table->timestamp('created_at');
                $table->unique('communication_message_id', 'appsumo_usage_message_unique');
                $table->index(['appsumo_license_id', 'month_started_on'], 'appsumo_usage_license_month');
                $table->foreign('appsumo_license_id', 'appsumo_usage_license_fk')->references('id')->on('appsumo_licenses')->cascadeOnDelete();
                $table->foreign('communication_message_id', 'appsumo_usage_message_fk')->references('id')->on('communication_messages')->cascadeOnDelete();
            });

            return;
        }

        // MySQL commits the table creation before running separate index and
        // foreign key statements. Recover an interrupted migration in place.
        if (! Schema::hasColumns($tableName, ['id', 'appsumo_license_id', 'communication_message_id', 'month_started_on', 'created_at'])) {
            throw new RuntimeException('Unexpected AppSumo email usage table. Review its schema before retrying.');
        }
        if (! Schema::hasIndex($tableName, ['communication_message_id'], 'unique')) {
            Schema::table($tableName, fn (Blueprint $table) => $table->unique('communication_message_id', 'appsumo_usage_message_unique'));
        }
        if (! Schema::hasIndex($tableName, ['appsumo_license_id', 'month_started_on'])) {
            Schema::table($tableName, fn (Blueprint $table) => $table->index(['appsumo_license_id', 'month_started_on'], 'appsumo_usage_license_month'));
        }

        $foreignKeys = collect(Schema::getForeignKeys($tableName));
        foreach ([
            ['appsumo_license_id', 'appsumo_licenses', 'appsumo_usage_license_fk'],
            ['communication_message_id', 'communication_messages', 'appsumo_usage_message_fk'],
        ] as [$column, $related, $name]) {
            $existing = $foreignKeys->first(fn (array $key): bool => $key['columns'] === [$column]);
            if (! $existing) {
                Schema::table($tableName, fn (Blueprint $table) => $table->foreign($column, $name)->references('id')->on($related)->cascadeOnDelete());
            } elseif ($existing['foreign_table'] !== $related || $existing['foreign_columns'] !== ['id'] || $existing['on_delete'] !== 'cascade') {
                throw new RuntimeException('Unexpected AppSumo email usage foreign key. Review its schema before retrying.');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('appsumo_client_email_usage');
    }
};
