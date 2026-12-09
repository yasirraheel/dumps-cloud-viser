<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Interface-condition exhibits follow-up, 2026-12-09 (Asif's report
 * on Bank B Question #80):
 *
 * 1. The five exhibits installed by migration 2026_12_09_000004
 *    (Questions #10, #80, #202, #205, #207) were cropped to the
 *    show-interface output only, so the exhibit itself did not show
 *    which question it belongs to. The payloads shipped with this
 *    migration are re-crops of the same source photos that include
 *    the photo's "Question #N" header band at the top, then the
 *    question line and the full output, ending at the same
 *    output-buffer line as before. Same filenames, so the source
 *    questions and their Duplicate bank copies pick them up.
 *
 * 2. The same questions also carried a cli_snippet text block that
 *    renders under the exhibit image. For #10 and #80 (and their
 *    duplicate copies) that text is a foreign GigabitEthernet0/1
 *    output that has nothing to do with the exhibit; for #202,
 *    #205 and #207 it duplicates the exhibit text. Either way it
 *    confuses next to the exhibit image, so the snippets are
 *    cleared for the five source questions and their duplicate
 *    copies, leaving only the exhibit. Guarded per row: the
 *    snippet is cleared only where one is set and an exhibit image
 *    is attached. Question #89's snippet was already cleared by
 *    migration 2026_12_09_000005 and is not touched here.
 */
return new class extends Migration {
    /** The five source questions and their Duplicate bank copies. */
    private array $questionIds = [13, 83, 205, 208, 210, 234, 235, 236, 237, 238];

    public function up(): void
    {
        $this->installExhibitPayloads();
        $this->clearSnippets();
    }

    public function down(): void
    {
        // Intentionally a no-op: the re-cropped exhibits and the
        // cleared snippets stay.
    }

    private function clearSnippets(): void
    {
        DB::table('questions')
            ->whereIn('id', $this->questionIds)
            ->whereNotNull('cli_snippet')
            ->whereNotNull('exhibit_image')
            ->update(['cli_snippet' => null]);
    }

    /**
     * Decodes the exhibit payloads (core/database/exhibit-payloads/*.b64)
     * into <repo root>/exhibits/new/. Same mechanism as migrations
     * 2026_12_09_000004 and 000005: the GitHub snapshot push accepts
     * text files only, so the binary exhibits travel encoded and are
     * decoded here, on the server. Deterministic and idempotent;
     * the re-cropped exhibits overwrite the earlier crops under the
     * same filenames.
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
            if (is_dir($normalized . DIRECTORY_SEPARATOR . 'exhibits')) {
                return $normalized;
            }
        }

        return base_path('..');
    }
};
