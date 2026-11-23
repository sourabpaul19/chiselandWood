<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Task workspace: progress + who outside the team can see the task, a discussion
 * (with internal notes), private file attachments, a checklist, an activity log, and
 * per-user "last read" markers for unread badges.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            $t->unsignedTinyInteger('progress')->default(0)->after('status_id');
            $t->boolean('client_visible')->default(false)->after('progress');
            $t->boolean('vendor_visible')->default(false)->after('client_visible');
        });

        Schema::create('task_comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('task_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('user_type', 20);                 // admin | staff | client | vendor (role at time of posting)
            $t->text('body');
            $t->boolean('is_internal')->default(false);  // internal notes are hidden from clients and vendors
            $t->timestamp('edited_at')->nullable();
            $t->timestamps();
            $t->index(['task_id', 'created_at']);
        });

        Schema::create('task_attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('task_id')->constrained()->cascadeOnDelete();
            $t->foreignId('task_comment_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('path');                          // on the private "local" disk, never web-accessible
            $t->string('original_name');
            $t->string('mime', 120)->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->boolean('is_internal')->default(false);
            $t->timestamps();
        });

        Schema::create('task_checklist_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('task_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->boolean('is_done')->default(false);
            $t->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('done_at')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('task_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('task_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 40);                      // created | status | priority | due_date | progress | assignees | checklist | visibility | file | title
            $t->string('summary');                       // human-readable, e.g. "changed status from To Do to In Progress"
            $t->boolean('is_internal')->default(false);
            $t->json('meta')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['task_id', 'created_at']);
        });

        Schema::create('task_reads', function (Blueprint $t) {
            $t->foreignId('task_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('last_read_at');
            $t->primary(['task_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_reads');
        Schema::dropIfExists('task_activities');
        Schema::dropIfExists('task_checklist_items');
        Schema::dropIfExists('task_attachments');
        Schema::dropIfExists('task_comments');
        Schema::table('tasks', fn (Blueprint $t) => $t->dropColumn(['progress', 'client_visible', 'vendor_visible']));
    }
};
