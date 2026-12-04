<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Separate website admin (/website-admin): its own accounts, not ERP portal users.
 *  role admin  - everything, including managing other website-admin accounts
 *  role editor - content, page sections, enquiries, careers, settings
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_admins', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role', 20)->default('editor');
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_login_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_admins');
    }
};
