<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Upgrade (phase 2):
     *   stock_movements          every change to a part's stock (delivery, used, returned, adjustment)
     *   job_order_status_logs    every status change of a job order (the timeline)
     *   service_reminder_contacts  when the shop called / texted a customer about a due service
     *   job_orders.amount_paid   payment tracking (Paid / Partial / Unpaid)
     *
     * The triggers that fill stock_movements and job_order_status_logs are in
     * database/sql/05_upgrades.sql.
     */
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            // Deleting a part is only allowed when it was never used in a job order (PartController),
            // so its delivery history can go with it.
            $table->foreignId('part_id')->constrained('parts')->cascadeOnDelete();
            $table->foreignId('job_order_id')->nullable()->constrained('job_orders')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 10);          // in, used, returned, adjust
            $table->integer('quantity');         // + adds to stock, - takes from stock
            $table->integer('stock_after');      // the stock right after this movement
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            // "History of one part, newest first".
            $table->index(['part_id', 'created_at'], 'idx_stock_movements_part_date');
        });

        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT chk_stock_movements_type CHECK (type IN ('in', 'used', 'returned', 'adjust'))");
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT chk_stock_movements_qty CHECK (quantity <> 0)');
        // The sign must match the type: a delivery or a return adds, "used" takes away.
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT chk_stock_movements_sign CHECK (
            (type IN ('in', 'returned') AND quantity > 0) OR (type = 'used' AND quantity < 0) OR type = 'adjust')");

        Schema::create('job_order_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_order_id')->constrained('job_orders')->cascadeOnDelete();
            $table->string('from_status', 15)->nullable();   // NULL = the job order was just created
            $table->string('to_status', 15);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at')->useCurrent();

            $table->index(['job_order_id', 'changed_at'], 'idx_status_logs_job_order');
        });

        Schema::create('service_reminder_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('motorcycle_id')->constrained('motorcycles')->cascadeOnDelete();
            $table->foreignId('service_type_id')->constrained('service_types')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method', 15);        // call, sms, messenger, visit
            $table->string('note', 255)->nullable();
            $table->timestamp('contacted_at')->useCurrent();

            $table->index(['motorcycle_id', 'service_type_id', 'contacted_at'], 'idx_reminder_contacts_lookup');
        });

        DB::statement("ALTER TABLE service_reminder_contacts ADD CONSTRAINT chk_reminder_contacts_method CHECK (method IN ('call', 'sms', 'messenger', 'visit'))");

        Schema::table('job_orders', function (Blueprint $table) {
            $table->decimal('amount_paid', 10, 2)->default(0);
        });

        DB::statement('ALTER TABLE job_orders ADD CONSTRAINT chk_job_orders_paid CHECK (amount_paid >= 0)');

        DB::unprepared(file_get_contents(database_path('sql/05_upgrades.sql')));
        // New tables need their grants (shop_app, shop_readonly).
        DB::unprepared(file_get_contents(database_path('sql/02_privileges.sql')));
    }

    public function down(): void
    {
        DB::unprepared('
            DROP TRIGGER IF EXISTS trg_job_orders_status_log ON job_orders;
            DROP FUNCTION IF EXISTS fn_log_job_order_status() CASCADE;
        ');
        // Put back the original stock function (without the movement log).
        DB::unprepared(file_get_contents(database_path('sql/01_db_objects.sql')));

        Schema::table('job_orders', function (Blueprint $table) {
            $table->dropColumn('amount_paid');
        });
        Schema::dropIfExists('service_reminder_contacts');
        Schema::dropIfExists('job_order_status_logs');
        Schema::dropIfExists('stock_movements');
    }
};
