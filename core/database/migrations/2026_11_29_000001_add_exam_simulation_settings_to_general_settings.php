<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('general_settings', function (Blueprint $table) {
            $table->json('exam_simulation_settings')->nullable()->after('exam_security_violation_limit');
            $table->json('exam_watermark_settings')->nullable()->after('exam_simulation_settings');
        });
    }

    public function down(): void
    {
        Schema::table('general_settings', function (Blueprint $table) {
            $table->dropColumn(['exam_simulation_settings', 'exam_watermark_settings']);
        });
    }
};
