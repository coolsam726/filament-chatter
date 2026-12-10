<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatter_subtypes', function (Blueprint $table): void {
            $table->id();
            $table->string('key');
            $table->string('name');
            $table->string('description')->nullable();
            $table->boolean('internal')->default(false);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('sequence')->default(0);
            $table->boolean('hidden')->default(false);
            $table->string('subject_type', 100)->default('');
            $table->foreignId('parent_id')->nullable()->constrained('chatter_subtypes')->nullOnDelete();
            $table->string('relation_field')->nullable();
            $table->timestamps();
            $table->unique(['key', 'subject_type'], 'chatter_subtypes_key_unique');
        });

        Schema::create('chatter_messages', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->string('author_type', 100)->nullable();
            $table->unsignedBigInteger('author_id')->nullable();
            $table->foreignId('subtype_id')->nullable()->constrained('chatter_subtypes')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('chatter_messages')->nullOnDelete();
            $table->string('kind', 32);
            $table->string('mail_subject')->nullable();
            $table->longText('body')->nullable();
            $table->string('record_label')->nullable();
            $table->string('email_message_id')->nullable()->index();
            $table->string('email_from')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('pinned_at')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->json('to_recipients')->nullable();
            $table->json('cc_recipients')->nullable();
            $table->json('mentioned')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['subject_type', 'subject_id', 'created_at'], 'chatter_messages_subject_idx');
            $table->index(['author_type', 'author_id'], 'chatter_messages_author_idx');
        });

        Schema::create('chatter_tracking_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('chatter_messages')->cascadeOnDelete();
            $table->string('field');
            $table->string('label');
            $table->unsignedInteger('sort')->default(0);
            $table->string('value_type', 32);
            $table->text('old_display')->nullable();
            $table->text('new_display')->nullable();
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->string('currency', 8)->nullable();
            $table->timestamps();
        });

        $now = now();

        DB::table('chatter_subtypes')->insert([
            [
                'key' => 'discussions',
                'name' => 'Discussions',
                'description' => null,
                'internal' => false,
                'is_default' => true,
                'sequence' => 10,
                'hidden' => false,
                'subject_type' => '',
                'parent_id' => null,
                'relation_field' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'note',
                'name' => 'Note',
                'description' => null,
                'internal' => true,
                'is_default' => false,
                'sequence' => 20,
                'hidden' => false,
                'subject_type' => '',
                'parent_id' => null,
                'relation_field' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'activities',
                'name' => 'Activities',
                'description' => null,
                'internal' => true,
                'is_default' => false,
                'sequence' => 30,
                'hidden' => false,
                'subject_type' => '',
                'parent_id' => null,
                'relation_field' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('chatter_tracking_values');
        Schema::dropIfExists('chatter_messages');
        Schema::dropIfExists('chatter_subtypes');
    }
};
