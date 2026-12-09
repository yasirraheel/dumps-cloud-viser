<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fixes the Duplicate & Variant bank mismatches found in the 2026-12-09
 * audit against the original source photos. The same corrections are
 * applied to the source-bank rows and to their duplicate-bank copies,
 * because each duplicate is an independent row holding its own copy.
 *
 *  1. Global #80 (Bank B Q#30, question 83) and its duplicate (question
 *     235): option A read "high collision rate" and the marked correct
 *     answer was B (duplex mismatch), while the original photo shows
 *     option A as "high throughput" with Correct Answer: A, which the
 *     output in the photo (full-duplex, 255/255 loads) supports. The
 *     option text and the correct answer are aligned to the photo.
 *
 *  2. Global #53 (Bank B Q#3, question 56) and its duplicate (question
 *     239): all four option texts are aligned word for word to the
 *     original photo. The correct answer (B) does not change.
 *
 *  3. The five "interface condition" variant questions (globals #10,
 *     #80, #202, #205, #207) and their duplicate copies had no exhibit
 *     at all: the show-interface output they ask about existed only
 *     inside the original source photos. Cropped exhibits ship as
 *     base64 payloads in core/database/exhibit-payloads/ and are
 *     installed to <repo root>/exhibits/new/, then linked on both the
 *     source-bank rows and the duplicate-bank rows.
 *
 * Every update is guarded by the exact value the audit found, so the
 * migration only changes rows that still hold the audited values, and
 * it is safe to re-run. No other questions or options are touched.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->installExhibitPayloads();
        $this->fixQuestion80();
        $this->fixQuestion53();
        $this->attachExhibits();
    }

    public function down(): void
    {
        // Intentionally a no-op: corrected texts, answers and exhibits stay.
    }

    private function fixQuestion80(): void
    {
        $pairs = [
            // question id => [option A id, currently marked correct option id]
            83 => [357, 358],
            235 => [897, 898],
        ];

        foreach ($pairs as $questionId => [$optionA, $oldCorrect]) {
            DB::table('options')
                ->where('id', $optionA)
                ->where('question_id', $questionId)
                ->where('title', 'A. high collision rate')
                ->update(['title' => 'A. high throughput']);

            $question = DB::table('questions')
                ->where('id', $questionId)
                ->first(['result_option_id', 'answer_data']);

            if ($question && (int) $question->result_option_id === $oldCorrect) {
                DB::table('questions')
                    ->where('id', $questionId)
                    ->update([
                        'result_option_id' => $optionA,
                        'answer_data' => json_encode([
                            'correct_indices' => [0],
                            'correct_option_ids' => [$optionA],
                        ]),
                    ]);
            }
        }
    }

    private function fixQuestion53(): void
    {
        $changes = [
            // option id => [audited current title, photo-exact title]
            244 => ['A. uses routers to create collision domains', 'A. uses routers create collision domains'],
            245 => ['B. uses the data link layer for MAC address learning and forwarding', 'B. uses the data link layer for communications'],
            246 => ['C. is responsible for sending data in a particular sequence', 'C. responsible for sending data in a particular sequence'],
            247 => ['D. operates at the transport layer to segment data', 'D. limits MAC address learning for faster transmission'],
            913 => ['A. uses routers to create collision domains', 'A. uses routers create collision domains'],
            914 => ['B. uses the data link layer for MAC address learning and forwarding', 'B. uses the data link layer for communications'],
            915 => ['C. is responsible for sending data in a particular sequence', 'C. responsible for sending data in a particular sequence'],
            916 => ['D. operates at the transport layer to segment data', 'D. limits MAC address learning for faster transmission'],
        ];

        foreach ($changes as $optionId => [$oldTitle, $newTitle]) {
            DB::table('options')
                ->where('id', $optionId)
                ->where('title', $oldTitle)
                ->update(['title' => $newTitle]);
        }
    }

    private function attachExhibits(): void
    {
        $map = [
            // exhibit path => [source-bank question id, duplicate-bank question id]
            'exhibits/new/10.png' => [13, 234],
            'exhibits/new/80.png' => [83, 235],
            'exhibits/new/202.png' => [205, 236],
            'exhibits/new/205.png' => [208, 237],
            'exhibits/new/207.png' => [210, 238],
        ];

        foreach ($map as $path => $questionIds) {
            DB::table('questions')
                ->whereIn('id', $questionIds)
                ->where(function ($query) {
                    $query->whereNull('exhibit_image')->orWhere('exhibit_image', '');
                })
                ->update(['exhibit_image' => $path]);
        }
    }

    /**
     * Decodes the exhibit payloads (core/database/exhibit-payloads/*.b64)
     * into <repo root>/exhibits/new/. The GitHub snapshot push accepts
     * text files only, so the binary exhibits travel encoded and are
     * decoded here, on the server. Deterministic and idempotent: the
     * same target bytes are written on every run. If the payload
     * directory is not present in the checkout, it quietly does nothing.
     */
    private function installExhibitPayloads(): void
    {
        $payloadDir = database_path('exhibit-payloads');
        if (!is_dir($payloadDir)) {
            return;
        }

        $targetDir = $this->resolveRepoRoot() . DIRECTORY_SEPARATOR . 'exhibits' . DIRECTORY_SEPARATOR . 'new';

        $files = glob($payloadDir . DIRECTORY_SEPARATOR . '*.b64') ?: [];
        sort($files);

        if ($files === []) {
            return;
        }

        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }

        foreach ($files as $payloadFile) {
            $targetName = basename($payloadFile, '.b64');
            if ($targetName === '' || $targetName === '.b64') {
                continue;
            }

            $encoded = file_get_contents($payloadFile);
            if ($encoded === false) {
                continue;
            }

            $decoded = base64_decode(preg_replace('/\s+/', '', $encoded) ?? '', true);
            if ($decoded === false || $decoded === '') {
                continue;
            }

            file_put_contents($targetDir . DIRECTORY_SEPARATOR . $targetName, $decoded);
        }
    }

    /**
     * The Laravel app lives in core/, while exhibits/ lives at the
     * repository root. Resolve that root defensively so the migration
     * also works if the app is ever run from the repository root.
     */
    private function resolveRepoRoot(): string
    {
        $candidates = [
            base_path('..'),
            base_path(),
        ];

        foreach ($candidates as $candidate) {
            $normalized = rtrim($candidate, DIRECTORY_SEPARATOR);
            if (is_dir($normalized . DIRECTORY_SEPARATOR . 'exhibits') || is_dir($normalized . DIRECTORY_SEPARATOR . 'original_sources')) {
                return $normalized;
            }
        }

        return rtrim(base_path('..'), DIRECTORY_SEPARATOR);
    }
};
