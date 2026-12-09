<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fixes Bank B Question #89 (question id 92), found on 2026-12-09: the
 * row held a completely different question than its original source
 * photo. The site showed "What is represented by the square brackets
 * in line 1 within this JSON schema?" with a Switch-1 JSON snippet and
 * correct answer B (array), while original_sources/89.webp shows
 * "What is represented by the curly brackets in line 3 within this
 * JSON schema?" with Correct Answer: A (object), the same question as
 * Bank D #199 over the shared numbered firewall/VPN/IDS JSON exhibit.
 *
 * The row is aligned to the photo, mirroring its sibling questions
 * #57 (id 60) and #199 (id 202):
 *   - title becomes the photo's exact question text,
 *   - the exhibit becomes exhibits/new/89.png (the shared numbered
 *     JSON exhibit, shipped as a base64 payload and installed below),
 *   - the foreign Switch-1 cli_snippet is cleared (siblings carry
 *     none; the Switch-1 content exists in no other bank row),
 *   - the correct answer becomes option A (id 395).
 * The option texts already match the photo and are not touched.
 *
 * The update is guarded by the exact wrong title the audit found, so
 * it only applies to a row still holding the mismatched question and
 * is safe to re-run. No other question is touched.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->installExhibitPayloads();
        $this->fixQuestion89();
    }

    public function down(): void
    {
        // Intentionally a no-op: the corrected question and exhibit stay.
    }

    private function fixQuestion89(): void
    {
        $oldTitle = 'Refer to the exhibit. What is represented by the square brackets in line 1 within this JSON schema? (Choose one answer)';
        $newTitle = 'Refer to the exhibit. What is represented by the curly brackets in line 3 within this JSON schema? (Choose one answer)';

        $question = DB::table('questions')
            ->where('id', 92)
            ->where('title', $oldTitle)
            ->first(['id', 'result_option_id']);

        if (!$question) {
            return;
        }

        DB::table('questions')
            ->where('id', 92)
            ->update([
                'title' => $newTitle,
                'exhibit_image' => 'exhibits/new/89.png',
                'cli_snippet' => null,
                'result_option_id' => 395,
                'answer_data' => json_encode([
                    'correct_indices' => [0],
                    'correct_option_ids' => [395],
                ]),
            ]);
    }

    /**
     * Decodes the exhibit payloads (core/database/exhibit-payloads/*.b64)
     * into <repo root>/exhibits/new/. Same mechanism as migration
     * 2026_12_09_000004: the GitHub snapshot push accepts text files
     * only, so the binary exhibits travel encoded and are decoded here,
     * on the server. Deterministic and idempotent.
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
