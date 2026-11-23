<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 9 - public website inside the portal (replaces the WordPress site).
 *  web_entries      : catalogues, living-space ideas, design studio, portfolio projects, testimonials, team, blog posts
 *  job_openings     : career page
 *  job_applications : CVs sent from the career page (HR)
 * Website enquiries are not stored here: every form becomes a Lead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_entries', function (Blueprint $t) {
            $t->id();
            $t->string('type', 20)->index();            // catalogue | idea | studio | project | testimonial | team | post
            $t->string('title');
            $t->string('slug');
            $t->string('category', 80)->nullable();
            $t->text('excerpt')->nullable();
            $t->longText('body')->nullable();           // cleaned HTML (App\Support\WebHtml)
            $t->string('cover')->nullable();            // path on the public disk
            $t->json('gallery')->nullable();            // list of public-disk paths
            $t->string('file')->nullable();             // catalogue PDF (public disk)
            $t->json('meta')->nullable();               // e.g. role / city / rating
            $t->boolean('is_published')->default(true);
            $t->boolean('is_featured')->default(false);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamp('published_at')->nullable();
            $t->unsignedBigInteger('wp_id')->nullable(); // set when imported from WordPress (re-import updates, never duplicates)
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['type', 'slug']);
            $t->index(['type', 'is_published', 'sort']);
        });

        Schema::create('job_openings', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('slug')->unique();
            $t->string('department', 80)->nullable();
            $t->string('location', 80)->nullable();
            $t->string('employment_type', 40)->default('Full time');
            $t->string('experience', 60)->nullable();
            $t->text('summary')->nullable();
            $t->longText('description')->nullable();
            $t->boolean('is_open')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->unsignedBigInteger('wp_id')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('job_applications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_opening_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('email');
            $t->string('phone', 20);
            $t->text('message')->nullable();
            $t->string('resume')->nullable();           // private "secure" disk
            $t->string('status', 20)->default('new');   // new | shortlisted | interview | rejected | hired
            $t->text('notes')->nullable();
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('job_openings');
        Schema::dropIfExists('web_entries');
    }
};
