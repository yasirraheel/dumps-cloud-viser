<?php

use App\Constants\Status;
use App\Models\Category;
use App\Models\Exam;
use App\Models\Option;
use App\Models\Plan;
use App\Models\Question;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            if (!Schema::hasColumn('questions', 'duplicate_reference')) {
                $table->string('duplicate_reference', 255)->nullable()->after('question_no');
            }
        });

        $category = Category::query()->orderBy('id')->first();
        if (!$category) {
            return;
        }

        // Ordered in pairs/groups so duplicate & variant questions appear side-by-side
        $sourceMap = [
            // Group 1: WLC GUI (100% Exact Duplicate)
            87  => 'From: Exam Bank B · Q#34 | Exact duplicate of: Exam Bank D · Q#34',
            187 => 'From: Exam Bank D · Q#34 | Exact duplicate of: Exam Bank B · Q#34',

            // Group 2: Interface Condition (Same Statement/Options, Different CLI Outputs)
            13  => 'From: Exam Bank A · Q#10 | Variant group: Bank B Q#30, Bank D Q#52/55/57',
            83  => 'From: Exam Bank B · Q#30 | Variant group: Bank A Q#10, Bank D Q#52/55/57',
            205 => 'From: Exam Bank D · Q#52 | Variant group: Bank A Q#10, Bank B Q#30, Bank D Q#55/57',
            208 => 'From: Exam Bank D · Q#55 | Variant group: Bank A Q#10, Bank B Q#30, Bank D Q#52/57',
            210 => 'From: Exam Bank D · Q#57 | Variant group: Bank A Q#10, Bank B Q#30, Bank D Q#52/55',

            // Group 3: Layer 2 Switch (Same Statement, Different Options)
            56  => 'From: Exam Bank B · Q#3 | Same statement as: Exam Bank D · Q#54',
            207 => 'From: Exam Bank D · Q#54 | Same statement as: Exam Bank B · Q#3',

            // Group 4: SW1 SSH Management (Same Statement, Different Exhibit/Options)
            23  => 'From: Exam Bank A · Q#20 | Same statement as: Exam Bank D · Q#56',
            209 => 'From: Exam Bank D · Q#56 | Same statement as: Exam Bank A · Q#20',

            // Group 5: Generative AI (Same Statement, Different Options/Answer)
            132 => 'From: Exam Bank C · Q#29 | Same statement as: Exam Bank D · Q#51',
            204 => 'From: Exam Bank D · Q#51 | Same statement as: Exam Bank C · Q#29',

            // Group 6: Wireless Encryption (Same Statement, Different Options)
            182 => 'From: Exam Bank D · Q#29 | Same statement as: Exam Bank D · Q#53',
            206 => 'From: Exam Bank D · Q#53 | Same statement as: Exam Bank D · Q#29',

            // Group 7: Cable Characteristics Drag & Drop (Same Prompt, Multi-mode vs Single-mode)
            219 => 'From: Drag & Drop Bank · Q#9 | Same prompt as: Drag & Drop Bank · Q#18',
            228 => 'From: Drag & Drop Bank · Q#18 | Same prompt as: Drag & Drop Bank · Q#9',
        ];

        DB::transaction(function () use ($category, $sourceMap) {
            $exam = Exam::query()->where('exam_type', 'duplicate_bank')->first();
            if (!$exam) {
                $exam = new Exam();
                $exam->category_id = $category->id;
                $exam->title = 'Duplicate & Variant Questions';
                $exam->description = 'Practice all repeated and statement-variant questions from Exam Banks A–D and Drag & Drop side by side, complete with source bank references.';
                $exam->instructions = 'Each question shows which original exam bank it came from and which duplicate or variant pair it belongs to.';
                $exam->slug = 'ccna-duplicate-variant-questions';
                $exam->question_quantity = count($sourceMap);
                $exam->duration = 45;
                $exam->pass_percentage = 84;
                $exam->subjects = [$category->name, 'Duplicate & Variant Questions'];
                $exam->exam_type = 'duplicate_bank';
                $exam->randomize_questions = false;
                $exam->randomize_options = false;
                $exam->show_answers = true;
                $exam->status = Status::ENABLE;
                $exam->result_published = Status::NO;
                $exam->start_at = now();
                $exam->result_published_at = now()->addYears(10);
                $exam->sort_order = ((int) Exam::query()->max('sort_order')) + 1;
                $exam->image = 'ccna-duplicate-bank.png';
                $exam->save();
            }

            if ($exam->questions()->exists()) {
                return;
            }

            $sourceQuestions = Question::with(['options' => fn ($q) => $q->orderBy('id')])
                ->whereIn('id', array_keys($sourceMap))
                ->get()
                ->keyBy('id');

            $order = 1;
            $clonedCount = 0;
            foreach ($sourceMap as $srcId => $refText) {
                $src = $sourceQuestions->get($srcId);
                if (!$src) {
                    continue;
                }

                $clone = new Question();
                $clone->exam_id = $exam->id;
                $clone->question_no = (string) $order;
                $clone->duplicate_reference = $refText;
                $clone->title = $src->title;
                $clone->question_type = $src->question_type;
                $clone->explanation = $src->explanation;
                $clone->exhibit_image = $src->exhibit_image;
                $clone->original_source_image = $src->original_source_image;
                $clone->cli_snippet = $src->cli_snippet;
                $clone->answer_data = $src->answer_data;
                $clone->sort_order = $order;
                $clone->result_option_id = null;
                $clone->status = Status::ENABLE;
                $clone->save();

                $optionIdMap = [];
                foreach ($src->options as $srcOpt) {
                    $newOpt = new Option();
                    $newOpt->question_id = $clone->id;
                    $newOpt->title = $srcOpt->title;
                    $newOpt->status = $srcOpt->status;
                    $newOpt->save();
                    $optionIdMap[(int) $srcOpt->id] = (int) $newOpt->id;
                }

                if ($src->result_option_id && isset($optionIdMap[(int) $src->result_option_id])) {
                    $clone->result_option_id = $optionIdMap[(int) $src->result_option_id];
                }

                $answerData = is_array($clone->answer_data) ? $clone->answer_data : [];
                if (!empty($answerData['correct_option_ids']) && is_array($answerData['correct_option_ids'])) {
                    $answerData['correct_option_ids'] = array_values(array_filter(array_map(
                        fn ($oldId) => $optionIdMap[(int) $oldId] ?? null,
                        $answerData['correct_option_ids']
                    )));
                    $clone->answer_data = $answerData;
                }

                $clone->save();
                $order++;
                $clonedCount++;
            }

            $exam->question_quantity = $clonedCount;
            $exam->save();

            $examId = (int) $exam->id;
            foreach (Plan::query()->get() as $plan) {
                $allowed = array_values(array_unique(array_map('intval', (array) ($plan->allowed_exams ?? []))));
                $limits = (array) ($plan->exam_question_limits ?? []);

                if ($plan->is_free) {
                    if (!in_array($examId, $allowed, true)) {
                        $allowed[] = $examId;
                    }
                    $limits[(string) $examId] = min(2, max(1, $clonedCount));
                } elseif (in_array(4, $allowed, true) || in_array(6, $allowed, true) || in_array(7, $allowed, true)) {
                    if (!in_array($examId, $allowed, true)) {
                        $allowed[] = $examId;
                    }
                    $limits[(string) $examId] = $clonedCount;
                }

                $plan->allowed_exams = $allowed;
                $plan->exam_question_limits = $limits;
                $plan->save();
            }
        });
    }

    public function down(): void
    {
        $exam = Exam::query()->where('exam_type', 'duplicate_bank')->first();
        if ($exam) {
            $examId = (int) $exam->id;
            foreach (Plan::query()->get() as $plan) {
                $allowed = array_values(array_filter(
                    array_map('intval', (array) ($plan->allowed_exams ?? [])),
                    fn ($id) => $id !== $examId
                ));
                $limits = (array) ($plan->exam_question_limits ?? []);
                unset($limits[(string) $examId]);
                $plan->allowed_exams = $allowed;
                $plan->exam_question_limits = $limits;
                $plan->save();
            }
            $questionIds = $exam->questions()->pluck('id');
            Option::query()->whereIn('question_id', $questionIds)->delete();
            $exam->questions()->delete();
            $exam->delete();
        }

        Schema::table('questions', function (Blueprint $table) {
            if (Schema::hasColumn('questions', 'duplicate_reference')) {
                $table->dropColumn('duplicate_reference');
            }
        });
    }
};
