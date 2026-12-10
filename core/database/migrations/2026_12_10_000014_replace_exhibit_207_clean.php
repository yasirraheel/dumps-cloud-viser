<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Bank D question #207 exhibit redraw, 2026-12-10 (asked by
 * Asif while attempting the question: the displayed exhibit
 * was a blurry photo crop and hard to read). The exhibit is
 * redrawn clean at high resolution with the text kept exactly
 * as in the original source photo, line for line (verified
 * against original_sources/207.webp: R18# prompt, "dollar
 * subnet", keepalive 60 sec, input queue 0/300/0/0, rates
 * 98000000 / 95000000, 1440403 output bytes). Only the
 * displayed exhibit file exhibits/new/207.png is replaced;
 * the original source image is never touched, and no
 * question text, option or answer changes.
 */
return new class extends Migration {
    public function up(): void
    {
        $payloadFile = database_path('exhibit-payloads' . DIRECTORY_SEPARATOR . '207.png.b64');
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

        file_put_contents($targetDir . DIRECTORY_SEPARATOR . '207.png', $decoded);
    }

    public function down(): void
    {
        // Intentionally a no-op: the clean exhibit stays.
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
