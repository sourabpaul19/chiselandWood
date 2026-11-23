<?php

namespace Tests\Feature\Erp;

use App\Models\InventoryVendor;
use App\Models\User;
use App\Models\Vendor;
use Tests\TestCase;

/** Contractors are CNT00001..., suppliers SUP00001... - one format each, made in one place. */
class PartyCodesTest extends TestCase
{
    public function test_existing_codes_use_one_format(): void
    {
        $this->assertSame([], Vendor::withTrashed()->pluck('vendor_id')->reject(fn ($c) => preg_match('/^CNT\d{5}$/', (string) $c))->values()->all());
        $this->assertSame([], InventoryVendor::withTrashed()->pluck('inventory_vendor_id')->reject(fn ($c) => preg_match('/^SUP\d{5}$/', (string) $c))->values()->all());
    }

    public function test_new_contractor_and_supplier_get_the_next_code(): void
    {
        $next = fn (string $col, $model, string $p) => $p . str_pad((string) ((int) $model::withTrashed()->get()->max(fn ($m) => (int) preg_replace('/\D/', '', $m->$col)) + 1), 5, '0', STR_PAD_LEFT);
        $expectC = $next('vendor_id', Vendor::class, 'CNT');
        $expectS = $next('inventory_vendor_id', InventoryVendor::class, 'SUP');
        $u = User::factory()->create(['role' => 'vendor']);
        $this->assertSame($expectC, Vendor::create(['user_id' => $u->id, 'status' => 'active', 'pincode' => '700001', 'vendor_state' => 'WB',
            'vendor_category_id' => \DB::table('vendor_categories')->value('id')])->vendor_id);
        $u2 = User::factory()->create(['role' => 'inventory_vendor']);
        $this->assertSame($expectS, InventoryVendor::create(['user_id' => $u2->id, 'status' => 'active', 'pincode' => '700001',
            'inventory_vendor_category_id' => \DB::table('inventory_vendor_categories')->value('id')])->inventory_vendor_id);
    }
}
