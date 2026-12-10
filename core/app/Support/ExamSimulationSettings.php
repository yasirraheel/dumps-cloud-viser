<?php

namespace App\Support;

class ExamSimulationSettings
{
    public const TIMER_OPTIONS = [
        'ccna_120',
        '90_mins',
        '60_mins',
        '30s_per_q',
        '60s_per_q',
        '90s_per_q',
    ];

    public static function defaults(): array
    {
        return [
            'timer' => '90_mins',
            'question_min' => 70,
            'question_max' => 80,
            'force_random_questions' => true,
            'allow_randomize_options' => false,
            'allow_live_score' => true,
            'allow_show_answer' => false,
            'default_randomize_options' => true,
            'default_live_score' => false,
            'default_show_answer' => false,
            'prevent_back' => true,
        ];
    }

    public static function current(): array
    {
        return self::normalize((array) (gs()->exam_simulation_settings ?? []));
    }

    public static function normalize(array $settings): array
    {
        $normalized = array_merge(self::defaults(), $settings);
        $normalized['timer'] = in_array($normalized['timer'], self::TIMER_OPTIONS, true)
            ? $normalized['timer']
            : self::defaults()['timer'];
        $normalized['question_min'] = min(100, max(1, (int) $normalized['question_min']));
        $normalized['question_max'] = min(100, max($normalized['question_min'], (int) $normalized['question_max']));
        $normalized['force_random_questions'] = (bool) $normalized['force_random_questions'];
        $normalized['allow_randomize_options'] = (bool) $normalized['allow_randomize_options'];
        $normalized['allow_live_score'] = (bool) $normalized['allow_live_score'];
        $normalized['allow_show_answer'] = (bool) $normalized['allow_show_answer'];
        $normalized['default_randomize_options'] = (bool) $normalized['default_randomize_options'];
        $normalized['default_live_score'] = (bool) $normalized['default_live_score'];
        $normalized['default_show_answer'] = (bool) $normalized['default_show_answer'];
        $normalized['prevent_back'] = (bool) $normalized['prevent_back'];

        return $normalized;
    }
}
