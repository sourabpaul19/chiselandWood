<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aadhaar for clients and vendors (see App\Models\Concerns\HasAadhaar).
 *  - aadhaar_encrypted : full number, encrypted with APP_KEY (never stored in plain text)
 *  - aadhaar_last4     : for masked display ("XXXX XXXX 1234") without decrypting
 *  - aadhaar_hash      : keyed HMAC, used only to stop the same number being saved twice
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['clients', 'vendors'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->text('aadhaar_encrypted')->nullable()->after('cin');
                $t->char('aadhaar_last4', 4)->nullable()->after('aadhaar_encrypted');
                $t->char('aadhaar_hash', 64)->nullable()->after('aadhaar_last4');
                $t->unique('aadhaar_hash', "{$table}_aadhaar_hash_unique");
            });
        }
    }

    public function down(): void
    {
        foreach (['clients', 'vendors'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropUnique("{$table}_aadhaar_hash_unique");
                $t->dropColumn(['aadhaar_encrypted', 'aadhaar_last4', 'aadhaar_hash']);
            });
        }
    }
};
