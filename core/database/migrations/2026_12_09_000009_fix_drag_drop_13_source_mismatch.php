<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Drag & Drop Question #13 (question id 223) source alignment,
 * 2026-12-09, reported by Asif from the runner: the stored items,
 * targets and matching were paraphrased and extended versions of
 * Jeremy's original in original_sources/d13.png. The database had
 * "or facial recognition" added to the fingerprint item, "using
 * CRL / OCSP" added to the revoke item, "PKI trust models" in
 * place of the photo's "public options", an invented
 * "Multifactor Authentication (MFA)" target, and the targets
 * renamed to "Biometrics 1/2" and "Digital Certificates 1/2".
 *
 * The photo's question has five items but only four targets
 * (Biometrics, Biometrics., Certificates, Certificates.) and
 * four correct matches; the "requires two or more authentication
 * methods..." item is an unmatched distractor in the original,
 * the same pattern as several other questions in this bank.
 * answer_data is replaced with the photo-exact content below.
 *
 * Guarded: the row is only updated when its current answer_data
 * still decodes to the audited state (it carries the invented MFA
 * target), so a hand-corrected row is left alone.
 */
return new class extends Migration {
    public function up(): void
    {
        $row = DB::table('questions')->where('id', 223)->first(['answer_data']);
        if (!$row) {
            return;
        }

        $current = json_decode((string) ($row->answer_data ?? ''), true);
        if (!is_array($current) || !isset($current['correctMatches']['Multifactor Authentication (MFA)'])) {
            return;
        }

        $fixed = [
            'items' => [
                'may use a fingerprint reader to authenticate users',
                'relies on a “something you are” paradigm',
                'requires two or more authentication methods to verify a user’s identity',
                'supports enterprise, third party, and public options',
                'issuer may revoke the digital credential',
            ],
            'targets' => [
                'Biometrics',
                'Biometrics.',
                'Certificates',
                'Certificates.',
            ],
            'correctMatches' => [
                'Biometrics' => 'may use a fingerprint reader to authenticate users',
                'Biometrics.' => 'relies on a “something you are” paradigm',
                'Certificates' => 'supports enterprise, third party, and public options',
                'Certificates.' => 'issuer may revoke the digital credential',
            ],
        ];

        DB::table('questions')
            ->where('id', 223)
            ->update(['answer_data' => json_encode($fixed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }

    public function down(): void
    {
        // Intentionally a no-op: the photo-exact content stays.
    }
};
