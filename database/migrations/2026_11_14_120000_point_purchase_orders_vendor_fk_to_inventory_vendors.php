<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase orders are raised against inventory (material) vendors - the PurchaseOrder
 * model, controller and views all use InventoryVendor - but the original foreign key
 * pointed at the `vendors` (project contractor) table, so creating a PO failed unless
 * a contractor with the same id happened to exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['vendor_id']);
            $table->foreign('vendor_id')->references('id')->on('inventory_vendors')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['vendor_id']);
            $table->foreign('vendor_id')->references('id')->on('vendors')->restrictOnDelete();
        });
    }
};
