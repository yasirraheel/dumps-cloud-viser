<?php

use App\Constants\Status;
use App\Models\Category;
use App\Models\Exam;
use App\Models\Lab;
use App\Models\Plan;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        $category = Category::query()->orderBy('id')->first();
        if (!$category) {
            return;
        }

        $labCount = max(1, Lab::query()->count());
        $sampleExam = Exam::query()->where('category_id', $category->id)->orderBy('id')->first();

        $exam = Exam::query()->where('exam_type', 'labs')->first();
        if (!$exam) {
            $exam = new Exam();
            $exam->category_id = $category->id;
            $exam->title = 'CCNA Hands-on Labs';
            $exam->description = 'Interactive CCNA 200-301 hands-on lab scenarios with topology exhibits, multi-task instructions, and step-by-step CLI solutions.';
            $exam->instructions = 'Review the network topology, complete each lab task, and verify your configuration using the solution exhibits and built-in CLI scratchpad.';
            $exam->slug = 'ccna-hands-on-labs';
            $exam->question_quantity = $labCount;
            $exam->duration = 90;
            $exam->pass_percentage = 80;
            $exam->subjects = [$category->name, 'Hands-on Labs'];
            $exam->exam_type = 'labs';
            $exam->randomize_questions = false;
            $exam->randomize_options = false;
            $exam->show_answers = true;
            $exam->status = Status::ENABLE;
            $exam->result_published = Status::NO;
            $exam->start_at = now();
            $exam->result_published_at = now()->addYears(10);
            $exam->sort_order = ((int) Exam::query()->max('sort_order')) + 1;
            $exam->image = $sampleExam?->image;
            $exam->save();
        } else {
            $exam->question_quantity = $labCount;
            $exam->save();
        }

        $examId = (int) $exam->id;
        foreach (Plan::query()->get() as $plan) {
            $allowed = array_values(array_unique(array_map('intval', (array) ($plan->allowed_exams ?? []))));
            $limits = (array) ($plan->exam_question_limits ?? []);

            if ($plan->is_free) {
                if (!in_array($examId, $allowed, true)) {
                    $allowed[] = $examId;
                }
                $limits[(string) $examId] = min(2, $labCount);
            } elseif (in_array(4, $allowed, true) || in_array(6, $allowed, true) || in_array(7, $allowed, true)) {
                if (!in_array($examId, $allowed, true)) {
                    $allowed[] = $examId;
                }
                $limits[(string) $examId] = $labCount;
            }

            $plan->allowed_exams = $allowed;
            $plan->exam_question_limits = $limits;
            $plan->save();
        }
    }

    public function down(): void
    {
        $exam = Exam::query()->where('exam_type', 'labs')->first();
        if (!$exam) {
            return;
        }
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
        $exam->delete();
    }
};
