<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('labs', function (Blueprint $table) {
            if (!Schema::hasColumn('labs', 'verified_by')) {
                $table->unsignedBigInteger('verified_by')->nullable()->after('metadata');
            }
            if (!Schema::hasColumn('labs', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verified_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('labs', function (Blueprint $table) {
            if (Schema::hasColumn('labs', 'verified_at')) {
                $table->dropColumn('verified_at');
            }
            if (Schema::hasColumn('labs', 'verified_by')) {
                $table->dropColumn('verified_by');
            }
        });
    }
};
