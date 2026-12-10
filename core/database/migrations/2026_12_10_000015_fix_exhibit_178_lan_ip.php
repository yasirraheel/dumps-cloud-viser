<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Bank D question #178 exhibit fix, 2026-12-10 (Asif flagged
 * it while attempting the question and asked for the exhibit
 * to be matched against the original source). Zoom-verified
 * against original_sources/178.webp: the photo's LAN
 * interface address is 10.148.2.1, which is also the relay
 * address used in all four options. The displayed exhibit
 * exhibits/new/178.png wrongly showed 10.185.2.1. The exhibit
 * is redrawn clean with the photo's text line for line and
 * the correct LAN address. Only the displayed exhibit file
 * is replaced; the original source image is never touched,
 * and no question text, option or answer changes.
 */
return new class extends Migration {
    public function up(): void
    {
        $payloadFile = database_path('exhibit-payloads' . DIRECTORY_SEPARATOR . '178.png.b64');
        if (!is_file($payloadFile)) {
            return;
        }

        $encoded = file_get_contents($payloadFile);
        if ($encoded === false) {
            return;
        }

        $decoded = base64_decode(preg_replace('/\s+/', '', $encoded) ?? '', true);
        if ($decoded === false || $decoded === '') {
            return;
        }

        $targetDir = $this->resolveRepoRoot() . DIRECTORY_SEPARATOR . 'exhibits' . DIRECTORY_SEPARATOR . 'new';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }

        file_put_contents($targetDir . DIRECTORY_SEPARATOR . '178.png', $decoded);
    }

    public function down(): void
    {
        // Intentionally a no-op: the corrected exhibit stays.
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
