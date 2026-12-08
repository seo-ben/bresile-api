<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_notifications')) {
            Schema::create('user_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')
                    ->constrained('users')
                    ->cascadeOnDelete();
                $table->string('type', 60)->default('info');
                $table->string('title', 180);
                $table->text('body');
                $table->string('action_tab', 40)->nullable()->default('overview');
                $table->string('icon', 50)->nullable()->default('fa-bell');
                $table->string('tone', 20)->default('info');
                $table->boolean('email_sent')->default(false);
                $table->timestamp('read_at')->nullable()->index();
                $table->timestamps();

                $table->index(['user_id', 'read_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
    }
};
