<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Terms, privacy... once an admin has edited them. Until then the text comes from resources/pages.
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 50)->unique();
            $table->mediumText('body'); // Markdown
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // The refund policy as it was when the booking was made: admins can change the policy from now on.
        Schema::table('bookings', function (Blueprint $table) {
            $table->json('refund_rules')->nullable();
        });
        $rules = DB::table('refund_policy_rules')->where('is_active', true)->orderByDesc('min_days_before')->get(['min_days_before', 'refund_percent', 'label']);
        if ($rules->isNotEmpty()) {
            DB::table('bookings')->update(['refund_rules' => $rules->toJson()]);
        }
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('refund_rules'));
        Schema::dropIfExists('pages');
    }
};
