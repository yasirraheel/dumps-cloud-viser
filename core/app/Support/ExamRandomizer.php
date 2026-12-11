<?php

namespace App\Support;

/**
 * Heavy randomization for exam attempts.
 *
 * Question order uses a Fisher-Yates shuffle driven by random_int and
 * keeps the best of several candidates, where "best" means the fewest
 * neighbouring questions from the same bank and the fewest neighbouring
 * questions with close original numbers. No question can repeat.
 *
 * Answer options are shuffled per question while the correct option's
 * position is balanced evenly across A, B, C, D and beyond, so the
 * correct answer does not cluster on one letter.
 */
class ExamRandomizer
{
    /**
     * @param  array<int, string|int>  $ids
     * @param  array<string, array{bank?: mixed, number?: mixed}>  $meta  keyed by question id
     * @return array<int, string|int>
     */
    public static function shuffleQuestions(array $ids, array $meta = []): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));

        if (count($ids) < 3) {
            return self::fisherYates($ids);
        }

        $best = null;
        $bestPenalty = PHP_INT_MAX;

        for ($attempt = 0; $attempt < 60; $attempt++) {
            $candidate = self::fisherYates($ids);
            $penalty = self::adjacencyPenalty($candidate, $meta);

            if ($penalty < $bestPenalty) {
                $best = $candidate;
                $bestPenalty = $penalty;
            }

            if ($bestPenalty === 0) {
                break;
            }
        }

        // Repair pass: random swaps that strictly reduce the penalty.
        // This pushes same-bank neighbours and close original numbers
        // apart far beyond what a plain shuffle achieves.
        $count = count($best);
        for ($i = 0; $i < 3000 && $bestPenalty > 0; $i++) {
            $a = random_int(0, $count - 1);
            $b = random_int(0, $count - 1);
            if ($a === $b) {
                continue;
            }
            [$best[$a], $best[$b]] = [$best[$b], $best[$a]];
            $penalty = self::adjacencyPenalty($best, $meta);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
            } else {
                [$best[$a], $best[$b]] = [$best[$b], $best[$a]];
            }
        }

        return $best;
    }

    /**
     * Build shuffled option orders with balanced correct positions.
     *
     * @param  array<int, string|int>  $orderedIds  question ids in attempt order
     * @param  iterable  $questions  questions keyed by id, each with options,
     *                               result_option_id and answer_data
     * @return array<string, array<int, int>>
     */
    public static function optionOrders(array $orderedIds, iterable $questions, bool $randomize): array
    {
        $orders = [];
        $positionCounts = [];

        foreach ($orderedIds as $questionId) {
            $question = $questions[(string) $questionId] ?? $questions[$questionId] ?? null;
            $optionIds = $question
                ? $question->options->pluck('id')->map(fn ($id) => (int) $id)->all()
                : [];

            if (!$randomize || count($optionIds) < 2) {
                $orders[(string) $questionId] = $optionIds;
                continue;
            }

            $correctIds = self::correctOptionIds($question, $optionIds);

            if (count($correctIds) !== 1) {
                // Drag-drop and multiple-selection questions keep a plain
                // full shuffle; there is no single correct position.
                $orders[(string) $questionId] = self::fisherYates($optionIds);
                continue;
            }

            $correctId = $correctIds[0];
            $wrongIds = self::fisherYates(array_values(array_diff($optionIds, [$correctId])));

            $slots = count($optionIds);
            $leastUsed = min(array_map(fn ($slot) => $positionCounts[$slot] ?? 0, range(0, $slots - 1)));
            $candidateSlots = array_values(array_filter(
                range(0, $slots - 1),
                fn ($slot) => ($positionCounts[$slot] ?? 0) === $leastUsed
            ));
            $position = $candidateSlots[random_int(0, count($candidateSlots) - 1)];
            $positionCounts[$position] = ($positionCounts[$position] ?? 0) + 1;

            array_splice($wrongIds, $position, 0, [$correctId]);
            $orders[(string) $questionId] = $wrongIds;
        }

        return $orders;
    }

    /**
     * Metadata for adjacency scoring, keyed by question id.
     *
     * @param  iterable  $questions
     * @return array<string, array{bank: mixed, number: int}>
     */
    public static function questionMeta(iterable $questions): array
    {
        $meta = [];

        foreach ($questions as $question) {
            $meta[(string) $question->id] = [
                'bank' => $question->exam_id ?? null,
                'number' => (int) ($question->question_no ?? $question->sort_order ?? 0),
            ];
        }

        return $meta;
    }

    private static function adjacencyPenalty(array $ids, array $meta): int
    {
        if (!$meta) {
            return 0;
        }

        $penalty = 0;

        for ($i = 1, $count = count($ids); $i < $count; $i++) {
            $previous = $meta[(string) $ids[$i - 1]] ?? null;
            $current = $meta[(string) $ids[$i]] ?? null;

            if (!$previous || !$current) {
                continue;
            }

            if ($previous['bank'] !== null && $previous['bank'] === $current['bank']) {
                $penalty += 2;
            }

            if ($previous['number'] && $current['number']
                && abs($previous['number'] - $current['number']) <= 2) {
                $penalty += 3;
            }
        }

        return $penalty;
    }

    private static function fisherYates(array $values): array
    {
        $values = array_values($values);

        for ($i = count($values) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$values[$i], $values[$j]] = [$values[$j], $values[$i]];
        }

        return $values;
    }

    private static function correctOptionIds($question, array $optionIds): array
    {
        $data = $question->answer_data ?? [];
        $data = is_string($data) ? (json_decode($data, true) ?: []) : (array) $data;

        $ids = array_values(array_filter(
            array_map('intval', (array) ($data['correct_option_ids'] ?? [])),
            fn ($id) => in_array($id, $optionIds, true)
        ));

        if (($question->question_type ?? '') !== 'multiple_selection' && !empty($question->result_option_id)) {
            return [(int) $question->result_option_id];
        }

        return $ids;
    }
}
