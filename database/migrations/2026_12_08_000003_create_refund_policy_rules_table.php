<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One platform-wide refund policy: cancel at least N days before the event → X% of the down payment back.
        Schema::create('refund_policy_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('min_days_before')->unique();
            $table->decimal('refund_percent', 5, 2);
            $table->string('label')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE refund_policy_rules ADD CONSTRAINT chk_refund_rules_percent CHECK (refund_percent BETWEEN 0 AND 100)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_policy_rules');
    }
};
