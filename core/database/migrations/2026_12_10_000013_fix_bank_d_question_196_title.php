<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bank D audit fix, 2026-12-10 (approved by Asif after the
 * audit report). One photo-verified correction:
 *  - Question #196 (id 199): the stored title reads "predictive
 *    Al models" (lowercase L); the original source photo reads
 *    "predictive AI models" (capital I). Options and the correct
 *    answer already match the photo and are not touched.
 * The update is guarded by the exact audited current value.
 * Note: Bank C question #107 carries "predictive Al" in both
 * the photo and the database, so it is deliberately untouched.
 */
return new class extends Migration {
    public function up(): void
    {
        $old = 'How do predictive Al models enhance network resource allocation? (Choose one answer)';
        $new = 'How do predictive AI models enhance network resource allocation? (Choose one answer)';

        $current = DB::table('questions')->where('id', 199)->value('title');
        if ($current === $old) {
            DB::table('questions')->where('id', 199)->update(['title' => $new]);
        }
    }

    public function down(): void
    {
        // Intentionally a no-op: the photo-exact text stays.
    }
};
