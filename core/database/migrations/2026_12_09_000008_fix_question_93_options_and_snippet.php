<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bank B Question #93 (question id 96) photo alignment, 2026-12-09.
 * Asif flagged this question in his Bank B attempt 48; the audit
 * re-check found two differences from the original source photo:
 *
 * 1. All four options drop the photo's "0:01:00" uptime strings
 *    (photo: "via 192.168.1.1, 0:01:00, Ethernet0"). The uptimes
 *    are restored exactly where the photo has them (option A x3,
 *    B x2, C x1, D x1); nothing else in the option texts changes.
 *
 * 2. The row carries a cli_snippet (a full "show ip route" output
 *    listing all three routes) that the photo does not have; the
 *    block also mirrors correct option A. The photo carries no
 *    exhibit or snippet for this question, so the snippet is
 *    cleared, guarded on the row still having one.
 *
 * Every option update is guarded by the audited old text from the
 * 2026-12-09 database export, so a row changed by hand is left
 * alone. Title, correct answer and question type already match
 * the photo and are untouched.
 */
return new class extends Migration {
    /** Option id => [audited old title, photo-exact title]. */
    private array $optionFixes = [
        412 => [
            'A. Gateway of last resort is 172.16.1.1 to network 0.0.0.0, O E2 10.0.0.0/8 [110/5] via 192.168.1.1, Ethernet0, O E2 10.0.0.0/16 [110/5] via 192.168.2.1, Ethernet1, O E2 10.0.0.0/24 [110/5] via 192.168.3.1, Ethernet2',
            'A. Gateway of last resort is 172.16.1.1 to network 0.0.0.0, O E2 10.0.0.0/8 [110/5] via 192.168.1.1, 0:01:00, Ethernet0, O E2 10.0.0.0/16 [110/5] via 192.168.2.1, 0:01:00, Ethernet1, O E2 10.0.0.0/24 [110/5] via 192.168.3.1, 0:01:00, Ethernet2',
        ],
        413 => [
            'B. Gateway of last resort is 172.16.1.1 to network 0.0.0.0, O E2 10.0.0.0/16 [110/5] via 192.168.2.1, Ethernet1, O E2 10.0.0.0/24 [110/5] via 192.168.3.1, Ethernet2',
            'B. Gateway of last resort is 172.16.1.1 to network 0.0.0.0, O E2 10.0.0.0/16 [110/5] via 192.168.2.1, 0:01:00, Ethernet1, O E2 10.0.0.0/24 [110/5] via 192.168.3.1, 0:01:00, Ethernet2',
        ],
        414 => [
            'C. Gateway of last resort is 172.16.1.1 to network 0.0.0.0, O E2 10.0.0.0/24 [110/5] via 192.168.3.1, Ethernet2',
            'C. Gateway of last resort is 172.16.1.1 to network 0.0.0.0, O E2 10.0.0.0/24 [110/5] via 192.168.3.1, 0:01:00, Ethernet2',
        ],
        415 => [
            'D. Gateway of last resort is 172.16.1.1 to network 0.0.0.0, O E2 10.0.0.0/8 [110/5] via 192.168.1.1, Ethernet0',
            'D. Gateway of last resort is 172.16.1.1 to network 0.0.0.0, O E2 10.0.0.0/8 [110/5] via 192.168.1.1, 0:01:00, Ethernet0',
        ],
    ];

    public function up(): void
    {
        foreach ($this->optionFixes as $optionId => [$oldTitle, $newTitle]) {
            DB::table('options')
                ->where('id', $optionId)
                ->where('question_id', 96)
                ->where('title', $oldTitle)
                ->update(['title' => $newTitle]);
        }

        DB::table('questions')
            ->where('id', 96)
            ->whereNotNull('cli_snippet')
            ->update(['cli_snippet' => null]);
    }

    public function down(): void
    {
        // Intentionally a no-op: the photo-exact options and the
        // cleared snippet stay.
    }
};
