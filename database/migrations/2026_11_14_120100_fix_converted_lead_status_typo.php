<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('lead_statuses')->where('name', 'Corverted')->update(['name' => 'Converted', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Intentionally left as-is: restoring a typo is never useful.
    }
};
