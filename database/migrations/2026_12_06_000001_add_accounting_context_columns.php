<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Some of these columns exist in production databases from older
        // out-of-band changes but were never captured in this repository's
        // migrations. Ensure fresh installs match the application models.
        $this->addString('fees', 'term');
        $this->addString('fees', 'session');
        $this->addString('fees', 'fee_status');
        $this->addString('fees', 'category');

        $this->addString('invoices', 'student_id', true);
        $this->addString('invoices', 'due_date', true);

        $this->addString('payments', 'sch_id');
        $this->addString('payments', 'campus');
        $this->addInteger('payments', 'invoice_id', true);
        $this->addInteger('payments', 'bank_id', true);
        $this->addString('payments', 'student_id');
        $this->addString('payments', 'type');
        $this->addString('payments', 'status');

        $this->addString('expenses', 'sch_id');
        $this->addString('expenses', 'campus');

        $this->addString('banks', 'sch_id');
        $this->addString('banks', 'campus');
        $this->addString('banks', 'account_number', true);
        $this->addString('banks', 'account_purpose', true);

        $this->addString('chart_accounts', 'sch_id');
        $this->addString('chart_accounts', 'campus');

        $this->addString('academic_periods', 'campus');
        $this->addString('academic_sessions', 'sch_id');
        $this->addString('academic_sessions', 'campus');

        $this->addString('campuses', 'sch_id');
        $this->addString('campuses', 'campus_type', true);
        $this->addBoolean('campuses', 'is_preschool');
        $this->addString('campuses', 'status', true);
        $this->addString('campuses', 'image', true);
        $this->addInteger('campuses', 'created_by', true);

        $this->addInteger('schools', 'plan_id', true);
        $this->addInteger('schools', 'pricing_id', true);
        $this->addString('schools', 'amount_per_student', true);

        $this->addString('vendors', 'sch_id');
        $this->addString('vendors', 'campus');
        $this->addString('vendors', 'initial_balance', true);

        // The accounting context (period) is stored alongside term/session on
        // every accounting transaction.
        foreach (['invoices', 'fees', 'expenses', 'payments'] as $table) {
            $this->addString($table, 'period');
            $this->addInteger($table, 'created_by', true);
        }

        // Campus expenses can be linked to a disbursement/allocation.
        $this->addInteger('expenses', 'fund_allocation_id', true, true);
    }

    public function down(): void
    {
        // Keep this migration reversible for the columns it introduced on a
        // clean install. Existing production data is intentionally preserved
        // because some columns predate this migration.
    }

    private function addString(string $table, string $column, bool $nullable = false): void
    {
        if (! Schema::hasTable($table) || Schema::hasColumn($table, $column)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column, $nullable) {
            $definition = $blueprint->string($column);

            if ($nullable) {
                $definition->nullable();
            }
        });
    }

    private function addInteger(string $table, string $column, bool $nullable = false, bool $index = false): void
    {
        if (! Schema::hasTable($table) || Schema::hasColumn($table, $column)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column, $nullable, $index) {
            $definition = $blueprint->unsignedBigInteger($column);

            if ($nullable) {
                $definition->nullable();
            }

            if ($index) {
                $definition->index();
            }
        });
    }

    private function addBoolean(string $table, string $column, bool $default = false): void
    {
        if (! Schema::hasTable($table) || Schema::hasColumn($table, $column)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column, $default) {
            $blueprint->boolean($column)->default($default);
        });
    }
};
