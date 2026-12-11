<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_question_marks')) {
            Schema::create('user_question_marks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('question_id')->index();
                $table->timestamps();
                $table->unique(['user_id', 'question_id']);
            });
        }

        // Backfill from every existing attempt's flagged questions so a
        // Mark for Review made anywhere shows everywhere from now on.
        $attempts = DB::table('attend_exams')
            ->whereNotNull('flagged_questions')
            ->get(['id', 'user_id', 'exam_id', 'question_order', 'exam_settings', 'flagged_questions']);

        foreach ($attempts as $attempt) {
            $flagged = json_decode($attempt->flagged_questions ?? '[]', true) ?: [];
            if (!$flagged) {
                continue;
            }

            $settings = json_decode($attempt->exam_settings ?? '{}', true) ?: [];
            $isCustom = !empty($settings['is_custom']);
            $exam = DB::table('exams')->where('id', $attempt->exam_id)->first();
            if (!$exam) {
                continue;
            }

            if ($isCustom) {
                $allIds = array_values(array_filter(array_map('intval', json_decode($attempt->question_order ?? '[]', true) ?: [])));
            } elseif (($exam->exam_type ?? '') === 'category_all') {
                $sourceIds = DB::table('exams')
                    ->where('category_id', $exam->category_id)
                    ->where('id', '!=', $exam->id)
                    ->whereNotIn('exam_type', ['category_all', 'labs', 'duplicate_bank'])
                    ->where('status', 1)
                    ->orderBy('sort_order')->orderBy('id')
                    ->pluck('id')->map(fn ($id) => (int) $id)->all();
                $allIds = $sourceIds
                    ? DB::table('questions')->whereIn('exam_id', $sourceIds)
                        ->orderByRaw('FIELD(exam_id, ' . implode(',', $sourceIds) . ')')
                        ->pluck('id')->map(fn ($id) => (int) $id)->all()
                    : [];
            } else {
                $allIds = DB::table('questions')->where('exam_id', $exam->id)
                    ->pluck('id')->map(fn ($id) => (int) $id)->all();
            }

            foreach ($flagged as $globalIndex) {
                $questionId = $allIds[(int) $globalIndex] ?? null;
                if ($questionId) {
                    DB::table('user_question_marks')->insertOrIgnore([
                        'user_id' => $attempt->user_id,
                        'question_id' => $questionId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_question_marks');
    }
};
