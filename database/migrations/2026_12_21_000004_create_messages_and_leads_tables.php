<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STATUSES = ['new', 'contacted', 'negotiating', 'converted', 'lost'];

    public function up(): void
    {
        // One conversation per customer per venue, with the venue's owner.
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('customer_read_id')->default(0); // last message each side has seen
            $table->unsignedBigInteger('owner_read_id')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->unique(['venue_id', 'customer_id']);
            $table->index(['customer_id', 'last_message_at']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->boolean('from_customer');                        // otherwise from the owner
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete(); // what it is about
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['conversation_id', 'id']);
        });

        // Owner's CRM: customers who asked but haven't booked.
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('status', self::STATUSES)->default('new');
            $table->string('lost_reason')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->timestamps();

            $table->index(['status', 'follow_up_on']);
        });

        // Ayojon's CRM: venue businesses that have no published venue yet.
        Schema::create('prospects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete(); // their owner account, if any
            $table->string('business_name')->nullable();             // the rest: only without an account
            $table->string('contact_name')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', self::STATUSES)->default('new');
            $table->string('lost_reason')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->timestamps();

            $table->index(['status', 'follow_up_on']);
        });

        // Private notes on either kind of lead.
        Schema::create('lead_notes', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
        });

        // Owners who signed up before this and never had a public venue.
        DB::table('users')->where('role', 'owner')->whereNull('deleted_at')
            ->whereNotExists(fn ($q) => $q->from('venues')->whereColumn('venues.owner_id', 'users.id')->whereIn('venues.status', ['approved', 'suspended']))
            ->orderBy('id')->get(['id', 'created_at'])
            ->each(fn (object $owner) => DB::table('prospects')->insert(['user_id' => $owner->id, 'created_at' => $owner->created_at ?? now(), 'updated_at' => now()]));
    }

    public function down(): void
    {
        foreach (['lead_notes', 'prospects', 'leads', 'messages', 'conversations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
