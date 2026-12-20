<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bulk-imported students have no passport photo yet (collected during
 * onboarding) and carry an imported_at marker: provenance, and the signal
 * that their index number is already official.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('students')) {
            return;
        }

        Schema::table('students', function (Blueprint $table) {
            $table->string('profile_pic')->nullable()->change();

            if (! Schema::hasColumn('students', 'imported_at')) {
                $table->timestamp('imported_at')->nullable()->after('approved');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('students')) {
            return;
        }

        Schema::table('students', function (Blueprint $table) {
            if (Schema::hasColumn('students', 'imported_at')) {
                $table->dropColumn('imported_at');
            }
        });
    }
};
