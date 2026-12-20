<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money sent back to a customer. The row is saved before Stripe is asked, so no refund is ever forgotten.
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('reference', 40)->unique();               // ours, sent to Stripe so it never refunds twice
            $table->decimal('amount', 12, 2);
            $table->enum('status', ['pending', 'succeeded', 'failed'])->default('pending');
            $table->string('reason');                                // shown to the customer
            $table->string('gateway_refund_id', 100)->nullable()->unique(); // Stripe refund, re_…
            $table->string('failure_reason')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();             // last time we asked Stripe
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['payment_id', 'status']);
            $table->index(['status', 'checked_at']);
        });

        Schema::table('payments', function (Blueprint $table) {
            // An admin has to look: the booking couldn't take the money, or a refund failed.
            $table->boolean('needs_attention')->default(false)->index();
        });
        DB::table('payments')->where('status', 'review')->update(['needs_attention' => true]);
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['needs_attention']);
            $table->dropColumn('needs_attention');
        });
        Schema::dropIfExists('refunds');
    }
};
