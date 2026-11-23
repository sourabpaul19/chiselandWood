<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Phase 8 - "Goods received, not invoiced": stock received on a purchase order waits here until its supplier bill is booked. */
return new class extends Migration
{
    public function up(): void
    {
        if (!DB::table('accounts')->where('system_key', 'grni')->exists()) {
            DB::table('accounts')->insert(['code' => '2150', 'name' => 'Goods received, not invoiced', 'type' => 'liability', 'group' => 'Payables',
                'system_key' => 'grni', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('accounts')->where('system_key', 'grni')->delete();
    }
};
