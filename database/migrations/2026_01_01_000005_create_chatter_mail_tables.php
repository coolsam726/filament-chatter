<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatter_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('key');
            $table->string('name');
            $table->string('subject_type', 100)->default('');
            $table->string('mail_subject')->nullable();
            $table->longText('body')->nullable();
            $table->json('default_recipients')->nullable();
            $table->timestamps();
            $table->unique(['key', 'subject_type'], 'chatter_templates_key_unique');
        });

        Schema::create('chatter_canned_responses', function (Blueprint $table): void {
            $table->id();
            $table->string('shortcut');
            $table->longText('body');
            $table->string('subject_type', 100)->default('');
            $table->timestamps();
            $table->unique(['shortcut', 'subject_type'], 'chatter_canned_shortcut_unique');
        });

        Schema::create('chatter_scheduled_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->string('author_type', 100)->nullable();
            $table->unsignedBigInteger('author_id')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('chatter_messages')->nullOnDelete();
            $table->string('kind', 32)->default('comment');
            $table->string('mail_subject')->nullable();
            $table->longText('body')->nullable();
            $table->timestamp('scheduled_at');
            $table->json('to_recipients')->nullable();
            $table->json('cc_recipients')->nullable();
            $table->json('attachment_paths')->nullable();
            $table->foreignId('posted_message_id')->nullable()->constrained('chatter_messages')->nullOnDelete();
            $table->timestamps();
            $table->index(['scheduled_at', 'posted_message_id'], 'chatter_scheduled_due_idx');
        });

        Schema::create('chatter_blacklists', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('chatter_aliases', function (Blueprint $table): void {
            $table->id();
            $table->string('local_part')->unique();
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('target_subject_type', 100);
            $table->json('alias_defaults')->nullable();
            $table->string('owner_type', 100)->nullable();
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->string('policy', 32)->default('everyone');
            $table->timestamps();
            $table->index(['subject_type', 'subject_id'], 'chatter_aliases_subject_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatter_aliases');
        Schema::dropIfExists('chatter_blacklists');
        Schema::dropIfExists('chatter_scheduled_messages');
        Schema::dropIfExists('chatter_canned_responses');
        Schema::dropIfExists('chatter_templates');
    }
};
