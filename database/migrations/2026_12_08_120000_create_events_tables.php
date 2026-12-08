<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('events')) {
            Schema::create('events', function (Blueprint $table) {
                $table->id();
                $table->string('title', 190);
                $table->text('description')->nullable();
                $table->enum('event_type', ['online', 'in_person'])->default('online');
                $table->dateTime('starts_at')->nullable();
                $table->string('location', 190)->nullable();
                $table->string('meeting_url', 255)->nullable();
                $table->string('cover_image_path', 255)->nullable();
                $table->boolean('requires_invitation')->default(false);
                $table->decimal('invitation_price', 10, 2)->nullable();
                $table->char('currency', 3)->default('EUR');
                $table->boolean('allow_exchange')->default(false);
                $table->boolean('is_published')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('event_participations')) {
            Schema::create('event_participations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->enum('status', [
                    'pending',
                    'accepted',
                    'payment_sent',
                    'paid',
                    'invitation_sent',
                    'confirmed',
                    'rejected',
                ])->default('pending');
                $table->text('user_note')->nullable();
                $table->string('payment_link', 500)->nullable();
                $table->string('payment_reference', 128)->nullable();
                $table->decimal('payment_amount', 10, 2)->nullable();
                $table->char('payment_currency', 3)->default('EUR');
                $table->timestamp('paid_at')->nullable();
                $table->string('invitation_document_path', 255)->nullable();
                $table->timestamp('invitation_sent_at')->nullable();
                $table->text('admin_note')->nullable();
                $table->timestamps();

                $table->unique(['event_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('event_messages')) {
            Schema::create('event_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_participation_id')
                    ->constrained('event_participations')
                    ->cascadeOnDelete();
                $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
                $table->enum('sender_role', ['student', 'admin'])->default('student');
                $table->text('message');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_messages');
        Schema::dropIfExists('event_participations');
        Schema::dropIfExists('events');
    }
};
