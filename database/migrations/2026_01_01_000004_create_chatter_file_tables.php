<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatter_attachments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('message_id')->nullable()->constrained('chatter_messages')->nullOnDelete();
            $table->string('disk', 32)->default('local');
            $table->string('path');
            $table->string('name');
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->string('uploader_type', 100)->nullable();
            $table->unsignedBigInteger('uploader_id')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->index(['subject_type', 'subject_id'], 'chatter_attachments_subject_idx');
        });

        Schema::create('chatter_reactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('chatter_messages')->cascadeOnDelete();
            $table->string('actor_type', 100);
            $table->unsignedBigInteger('actor_id');
            $table->string('emoji', 32);
            $table->timestamps();
            $table->unique(['message_id', 'actor_type', 'actor_id', 'emoji'], 'chatter_reactions_unique');
        });

        Schema::create('chatter_link_previews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('chatter_messages')->cascadeOnDelete();
            $table->string('url');
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('image_url')->nullable();
            $table->boolean('hidden')->default(false);
            $table->string('status', 16)->default('pending');
            $table->timestamps();
            $table->unique(['message_id', 'url'], 'chatter_link_previews_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatter_link_previews');
        Schema::dropIfExists('chatter_reactions');
        Schema::dropIfExists('chatter_attachments');
    }
};
