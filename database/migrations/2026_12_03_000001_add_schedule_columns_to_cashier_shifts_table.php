<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('cashier_shifts', function (Blueprint $table): void {
            $table->foreignId('employee_schedule_id')
                ->nullable()
                ->after('cashier_id')
                ->constrained('employee_schedules')
                ->nullOnDelete();
            $table->string('schedule_name_snapshot', 50)->nullable()->after('employee_schedule_id');
            $table->date('schedule_date')->nullable()->after('schedule_name_snapshot');
            $table->time('scheduled_start_time')->nullable()->after('schedule_date');
            $table->time('scheduled_end_time')->nullable()->after('scheduled_start_time');

            $table->index('employee_schedule_id', 'idx_cashier_shifts_schedule');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                CREATE UNIQUE INDEX uq_cashier_shifts_single_open
                ON cashier_shifts ((1))
                WHERE status = 'open'
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS uq_cashier_shifts_single_open');
        }

        Schema::table('cashier_shifts', function (Blueprint $table): void {
            $table->dropIndex('idx_cashier_shifts_schedule');
            $table->dropConstrainedForeignId('employee_schedule_id');
            $table->dropColumn([
                'schedule_name_snapshot',
                'schedule_date',
                'scheduled_start_time',
                'scheduled_end_time',
            ]);
        });
    }
};

