<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatter_activity_types', function (Blueprint $table): void {
            $table->id();
            $table->string('key');
            $table->string('name');
            $table->string('category', 32)->default('todo');
            $table->string('icon')->nullable();
            $table->unsignedInteger('delay_count')->default(0);
            $table->string('delay_unit', 16)->default('days');
            $table->text('default_note')->nullable();
            $table->string('assignee_strategy', 32)->default('current_user');
            $table->string('subject_type', 100)->default('');
            $table->foreignId('next_type_id')->nullable();
            $table->foreignId('template_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['key', 'subject_type'], 'chatter_activity_types_key_unique');
        });

        Schema::create('chatter_activities', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->foreignId('activity_type_id')->constrained('chatter_activity_types')->cascadeOnDelete();
            $table->string('summary')->nullable();
            $table->longText('note')->nullable();
            $table->timestamp('due_at');
            $table->string('assignee_type', 100)->nullable();
            $table->unsignedBigInteger('assignee_id')->nullable();
            $table->string('requester_type', 100)->nullable();
            $table->unsignedBigInteger('requester_id')->nullable();
            $table->string('status', 16)->default('open');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->longText('feedback')->nullable();
            $table->foreignId('message_id')->nullable()->constrained('chatter_messages')->nullOnDelete();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id', 'status'], 'chatter_activities_subject_idx');
            $table->index(['assignee_type', 'assignee_id', 'due_at'], 'chatter_activities_assignee_idx');
        });

        Schema::create('chatter_activity_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('key');
            $table->string('name');
            $table->string('subject_type', 100)->default('');
            $table->timestamps();
            $table->unique(['key', 'subject_type'], 'chatter_activity_plans_key_unique');
        });

        Schema::create('chatter_activity_plan_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_id')->constrained('chatter_activity_plans')->cascadeOnDelete();
            $table->string('type_key');
            $table->string('delay')->nullable();
            $table->string('summary')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        $now = now();

        DB::table('chatter_activity_types')->insert([
            ['key' => 'todo', 'name' => 'To-do', 'category' => 'todo', 'icon' => 'heroicon-o-clipboard-document-check', 'delay_count' => 0, 'delay_unit' => 'days', 'default_note' => null, 'assignee_strategy' => 'current_user', 'subject_type' => '', 'next_type_id' => null, 'template_id' => null, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'email', 'name' => 'Email', 'category' => 'email', 'icon' => 'heroicon-o-envelope', 'delay_count' => 0, 'delay_unit' => 'days', 'default_note' => null, 'assignee_strategy' => 'current_user', 'subject_type' => '', 'next_type_id' => null, 'template_id' => null, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'call', 'name' => 'Call', 'category' => 'call', 'icon' => 'heroicon-o-phone', 'delay_count' => 0, 'delay_unit' => 'days', 'default_note' => null, 'assignee_strategy' => 'current_user', 'subject_type' => '', 'next_type_id' => null, 'template_id' => null, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'meeting', 'name' => 'Meeting', 'category' => 'meeting', 'icon' => 'heroicon-o-users', 'delay_count' => 0, 'delay_unit' => 'days', 'default_note' => null, 'assignee_strategy' => 'current_user', 'subject_type' => '', 'next_type_id' => null, 'template_id' => null, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'upload', 'name' => 'Upload document', 'category' => 'upload', 'icon' => 'heroicon-o-paper-clip', 'delay_count' => 0, 'delay_unit' => 'days', 'default_note' => null, 'assignee_strategy' => 'current_user', 'subject_type' => '', 'next_type_id' => null, 'template_id' => null, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('chatter_activity_plan_lines');
        Schema::dropIfExists('chatter_activity_plans');
        Schema::dropIfExists('chatter_activities');
        Schema::dropIfExists('chatter_activity_types');
    }
};
