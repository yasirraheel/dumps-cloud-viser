<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Installs the lab image files that travel with the codebase as base64
 * payloads (the GitHub snapshot push accepts text files only, so the binary
 * lab images are shipped encoded and decoded here, on the server).
 *
 * Payload layout (relative to core/database/lab-image-payloads/):
 *   originals/<name>.webp.b64   -> <repo root>/original_sources/labs/<name>.webp
 *   topologies/<name>.png.b64   -> <repo root>/lab_assets/<name>.png (overwrite)
 *
 * This migration never touches any database table. It only writes image
 * files, deterministically overwriting the same target bytes on every run,
 * so it is idempotent and safe to re-run. If the payload directory is not
 * present in the checkout, it quietly does nothing.
 */
return new class extends Migration {
    public function up(): void
    {
        $payloadBase = database_path('lab-image-payloads');
        if (!is_dir($payloadBase)) {
            return;
        }

        $repoRoot = $this->resolveRepoRoot();

        $this->installGroup($payloadBase . DIRECTORY_SEPARATOR . 'originals', $repoRoot . DIRECTORY_SEPARATOR . 'original_sources' . DIRECTORY_SEPARATOR . 'labs');
        $this->installGroup($payloadBase . DIRECTORY_SEPARATOR . 'topologies', $repoRoot . DIRECTORY_SEPARATOR . 'lab_assets');
    }

    public function down(): void
    {
        // Intentionally a no-op: the decoded image files are left in place.
    }

    /**
     * The Laravel app lives in core/, while original_sources/ and lab_assets/
     * live at the repository root. Resolve that root defensively so the
     * migration also works if the app is ever run from the repository root.
     */
    private function resolveRepoRoot(): string
    {
        $candidates = [
            base_path('..'),
            base_path(),
        ];

        foreach ($candidates as $candidate) {
            $normalized = rtrim($candidate, DIRECTORY_SEPARATOR);
            if (is_dir($normalized . DIRECTORY_SEPARATOR . 'lab_assets') || is_dir($normalized . DIRECTORY_SEPARATOR . 'original_sources')) {
                return $normalized;
            }
        }

        return rtrim(base_path('..'), DIRECTORY_SEPARATOR);
    }

    private function installGroup(string $payloadDir, string $targetDir): void
    {
        if (!is_dir($payloadDir)) {
            return;
        }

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
};
