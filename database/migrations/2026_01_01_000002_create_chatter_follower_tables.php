<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatter_followers', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->string('actor_type', 100);
            $table->unsignedBigInteger('actor_id');
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id', 'actor_type', 'actor_id'], 'chatter_followers_unique');
            $table->index(['actor_type', 'actor_id'], 'chatter_followers_actor_idx');
        });

        Schema::create('chatter_follower_subtype', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('follower_id')->constrained('chatter_followers')->cascadeOnDelete();
            $table->foreignId('subtype_id')->constrained('chatter_subtypes')->cascadeOnDelete();
            $table->unique(['follower_id', 'subtype_id'], 'chatter_follower_subtype_unique');
        });

        Schema::create('chatter_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('chatter_messages')->cascadeOnDelete();
            $table->string('recipient_type', 100);
            $table->unsignedBigInteger('recipient_id');
            $table->string('channel', 32);
            $table->string('status', 32)->default('pending');
            $table->text('failure_reason')->nullable();
            $table->unsignedInteger('bounce_count')->default(0);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['recipient_type', 'recipient_id'], 'chatter_notifications_recipient_idx');
            $table->index(['message_id', 'status'], 'chatter_notifications_status_idx');
        });

        Schema::create('chatter_preferences', function (Blueprint $table): void {
            $table->id();
            $table->string('user_type', 100);
            $table->unsignedBigInteger('user_id');
            $table->string('channel', 32)->default('database');
            $table->longText('signature')->nullable();
            $table->boolean('include_signature')->default(true);
            $table->timestamps();
            $table->unique(['user_type', 'user_id'], 'chatter_preferences_user_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatter_preferences');
        Schema::dropIfExists('chatter_notifications');
        Schema::dropIfExists('chatter_follower_subtype');
        Schema::dropIfExists('chatter_followers');
    }
};
