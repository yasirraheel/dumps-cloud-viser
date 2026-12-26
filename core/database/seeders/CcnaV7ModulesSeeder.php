<?php

namespace Database\Seeders;

use App\Constants\Status;
use App\Models\Category;
use App\Models\Exam;
use App\Models\Plan;
use App\Models\Question;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CcnaV7ModulesSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/ccna_v7_modules.json');
        if (!file_exists($jsonPath)) {
            $this->command?->error("Missing seeder payload: {$jsonPath}");
            return;
        }

        $categoriesData = json_decode(file_get_contents($jsonPath), true);
        if (!is_array($categoriesData)) {
            $this->command?->error("Invalid JSON in {$jsonPath}");
            return;
        }

        // Ensure existing Cisco CCNA 200-301 stays 4th with matching thumbnail
        Category::where('slug', 'cisco-ccna-200-301')->update([
            'sort_order' => 4,
            'image'      => 'ccna-200-301.png',
        ]);

        $newCategoryIds = [];
        $newExamIds = [];

        foreach ($categoriesData as $catPayload) {
            $category = Category::updateOrCreate(
                ['slug' => $catPayload['slug']],
                [
                    'name'       => $catPayload['name'],
                    'image'      => $catPayload['image'],
                    'sort_order' => (int) ($catPayload['sort_order'] ?? 0),
                    'status'     => Status::ENABLE,
                ]
            );
            $newCategoryIds[] = (int) $category->id;

            foreach ($catPayload['exams'] as $examPayload) {
                $qCount = count($examPayload['questions'] ?? []);
                $exam = Exam::updateOrCreate(
                    ['slug' => $examPayload['slug']],
                    [
                        'category_id'         => $category->id,
                        'title'               => $examPayload['title'],
                        'description'         => $examPayload['description'],
                        'instructions'        => $examPayload['instructions'],
                        'image'               => $examPayload['image'],
                        'exam_type'           => 'practice',
                        'duration'            => (int) ($examPayload['duration'] ?? 60),
                        'question_quantity'   => $qCount,
                        'pass_percentage'     => (int) ($examPayload['pass_percentage'] ?? 70),
                        'subjects'            => [$catPayload['name']],
                        'randomize_questions' => false,
                        'randomize_options'   => false,
                        'show_answers'        => true,
                        'sort_order'          => (int) ($examPayload['sort_order'] ?? 0),
                        'start_at'            => now()->subMinute(),
                        'result_published_at' => now()->addYears(10),
                        'status'              => Status::ENABLE,
                    ]
                );
                $newExamIds[] = (int) $exam->id;

                DB::transaction(function () use ($exam, $examPayload) {
                    $existingIds = Question::where('exam_id', $exam->id)->pluck('id');
                    if ($existingIds->isNotEmpty()) {
                        DB::table('options')->whereIn('question_id', $existingIds)->delete();
                        Question::whereIn('id', $existingIds)->delete();
                    }

                    foreach ($examPayload['questions'] as $qData) {
                        $q = new Question();
                        $q->exam_id       = $exam->id;
                        $q->title         = $qData['title'];
                        $q->question_type = $qData['question_type'];
                        $q->exhibit_image = $qData['exhibit_image'] ?? null;
                        $q->cli_snippet   = $qData['cli_snippet'] ?? null;
                        $q->explanation   = $qData['explanation'] ?? null;
                        $q->sort_order    = (int) ($qData['sort_order'] ?? 0);
                        $q->status        = Status::ENABLE;

                        if ($qData['question_type'] === 'drag_drop') {
                            $q->answer_data = $qData['answer_data'];
                            $q->result_option_id = null;
                            $q->save();
                        } else {
                            $q->answer_data = ['correct_indices' => $qData['correct'] ?? [0]];
                            $q->save();

                            $optionIds = [];
                            foreach ($qData['options'] ?? [] as $optText) {
                                $opt = $q->options()->create([
                                    'title'  => $optText,
                                    'status' => Status::ENABLE,
                                ]);
                                $optionIds[] = (int) $opt->id;
                            }

                            $correctIndices = $qData['correct'] ?? [0];
                            $correctIds = [];
                            foreach ($correctIndices as $ci) {
                                if (isset($optionIds[$ci])) {
                                    $correctIds[] = $optionIds[$ci];
                                }
                            }
                            $q->answer_data = [
                                'correct_indices'    => $correctIndices,
                                'correct_option_ids' => $correctIds,
                            ];
                            $q->result_option_id = $correctIds[0] ?? null;
                            $q->save();
                        }
                    }
                });
            }
        }

        // Grant access on any Plan that already includes Cisco CCNA 200-301
        $ccna200301 = Category::where('slug', 'cisco-ccna-200-301')->first();
        if ($ccna200301) {
            foreach (Plan::all() as $plan) {
                if ($plan->allowsCategory((int) $ccna200301->id)) {
                    $cats = array_values(array_unique(array_merge($plan->accessCategoryIds(), $newCategoryIds)));
                    $exams = array_values(array_unique(array_merge($plan->accessExamIds(), $newExamIds)));
                    $plan->allowed_categories = $cats;
                    $plan->allowed_exams = $exams;
                    $plan->save();
                }
            }
        }

        $this->command?->info('Seeded CCNA v7 ITN, SRWE, ENSA categories and 25 exams cleanly.');
    }
}
