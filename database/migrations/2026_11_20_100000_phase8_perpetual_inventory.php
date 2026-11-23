<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8 - perpetual inventory: stock on hand is an asset in the books, and every stock movement posts to the ledger
 * (purchase receipts move cost out of "Material consumed" into Inventory; issues, sales, wastage and production move it back out).
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach ([
            ['1600', 'Inventory - stock in stores', 'asset', 'Inventories', 'inventory'],
            ['5150', 'Cost of goods sold - retail', 'expense', 'Direct costs', 'cogs'],
            ['5180', 'Factory material consumed', 'expense', 'Direct costs', 'factory_material'],
            ['5190', 'Production cost absorbed into stock', 'expense', 'Direct costs', 'production_absorbed'],
        ] as [$code, $name, $type, $group, $key]) {
            if (!DB::table('accounts')->where('system_key', $key)->exists()) {
                DB::table('accounts')->insert(['code' => $code, 'name' => $name, 'type' => $type, 'group' => $group, 'system_key' => $key,
                    'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('accounts')->whereIn('system_key', ['inventory', 'cogs', 'factory_material', 'production_absorbed'])->pluck('id');
        DB::table('journal_entries')->where('source_type', \App\Models\StockLedger::class)->delete();
        DB::table('accounts')->whereIn('id', $ids)->delete();
    }
};
