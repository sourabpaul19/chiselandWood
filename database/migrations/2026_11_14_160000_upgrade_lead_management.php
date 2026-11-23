<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Professional lead management:
 *  - richer lead details (company, site, property, scope, timeline, priority)
 *  - conversion link to the client / vendor record a lead became
 *  - an ordered sales pipeline (lead_statuses.position + stage flags)
 *  - lead_activities: calls, meetings, site visits, notes, stage changes, follow-ups
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->string('company_name')->nullable()->after('name');
            $t->string('alternate_phone', 20)->nullable()->after('phone');
            $t->string('address', 500)->nullable()->after('alternate_phone');
            $t->string('city', 100)->nullable()->after('address');
            $t->string('state', 50)->nullable()->after('city');
            $t->string('pincode', 6)->nullable()->after('state');
            $t->string('property_type', 50)->nullable()->after('lead_type');   // Apartment, Villa, Office, Shop, Restaurant…
            $t->unsignedInteger('area_sqft')->nullable()->after('property_type');
            $t->text('requirements')->nullable()->after('area_sqft');           // scope of work
            $t->date('expected_start_date')->nullable()->after('requirements');
            $t->enum('priority', ['hot', 'warm', 'cold'])->default('warm')->after('lead_status_id');
            $t->string('lost_reason')->nullable()->after('priority');
            $t->timestamp('last_contacted_at')->nullable()->after('follow_up_date');
            $t->string('converted_type', 10)->nullable()->after('status');       // client | vendor
            $t->unsignedBigInteger('converted_id')->nullable()->after('converted_type');
            $t->timestamp('converted_at')->nullable()->after('converted_id');
            $t->foreignId('converted_by')->nullable()->after('converted_at')->constrained('users')->nullOnDelete();
            $t->index(['converted_type', 'converted_id']);
        });

        Schema::table('lead_statuses', function (Blueprint $t) {
            $t->unsignedSmallInteger('position')->default(0)->after('name');
            $t->string('color', 7)->nullable()->after('position');
            $t->boolean('is_won')->default(false)->after('color');
            $t->boolean('is_lost')->default(false)->after('is_won');
        });

        Schema::create('lead_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 20);           // note | call | email | whatsapp | meeting | site_visit | quotation | stage | follow_up | assignment | converted | created
            $t->text('body')->nullable();
            $t->string('outcome', 120)->nullable();
            $t->json('meta')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['lead_id', 'created_at']);
        });

        // ---- Pipeline stages (keep anything the office already created) ----
        $now = now();
        if (!DB::table('lead_statuses')->where('name', 'Contacted')->exists()) {
            DB::table('lead_statuses')->where('name', 'Ongoing')->update(['name' => 'Contacted', 'updated_at' => $now]);
        }
        $stages = [
            ['New', 1, '#6f6a64', false, false],
            ['Contacted', 2, '#2b6cb0', false, false],
            ['Site Visit', 3, '#8a4f7d', false, false],
            ['Quotation Sent', 4, '#d08a1f', false, false],
            ['Negotiation', 5, '#9d4f1e', false, false],
            ['Converted', 6, '#1a7f5a', true, false],
            ['Lost', 7, '#c23b33', false, true],
        ];
        foreach ($stages as [$name, $pos, $color, $won, $lost]) {
            $row = ['position' => $pos, 'color' => $color, 'is_won' => $won, 'is_lost' => $lost, 'updated_at' => $now];
            DB::table('lead_statuses')->where('name', $name)->exists()
                ? DB::table('lead_statuses')->where('name', $name)->update($row)
                : DB::table('lead_statuses')->insert($row + ['name' => $name, 'status' => 'active', 'created_at' => $now]);
        }
        // Anything else the office added sits between Negotiation and the closed stages.
        DB::table('lead_statuses')->where('position', 0)->update(['position' => 5]);
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_activities');
        Schema::table('lead_statuses', fn (Blueprint $t) => $t->dropColumn(['position', 'color', 'is_won', 'is_lost']));
        Schema::table('leads', function (Blueprint $t) {
            $t->dropConstrainedForeignId('converted_by');
            $t->dropIndex(['converted_type', 'converted_id']);
            $t->dropColumn(['company_name', 'alternate_phone', 'address', 'city', 'state', 'pincode', 'property_type', 'area_sqft',
                'requirements', 'expected_start_date', 'priority', 'lost_reason', 'last_contacted_at', 'converted_type', 'converted_id', 'converted_at']);
        });
    }
};
