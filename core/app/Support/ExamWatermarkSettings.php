<?php

namespace App\Support;

class ExamWatermarkSettings
{
    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'lines' => [
                '{site_name} · User ID {user_id} · {username}',
                'Session #{session_id} · {exam_title}',
                '{site_name} · {email} · Protected exam content',
            ],
            'opacity' => 20,
            'density' => 4,
        ];
    }

    public static function current(): array
    {
        return self::normalize((array) (gs()->exam_watermark_settings ?? []));
    }

    public static function normalize(array $settings): array
    {
        $defaults = self::defaults();
        $lines = array_values(array_filter(array_map(
            fn ($line) => trim((string) $line),
            (array) ($settings['lines'] ?? $defaults['lines'])
        ), fn ($line) => $line !== ''));

        return [
            'enabled' => array_key_exists('enabled', $settings)
                ? (bool) $settings['enabled']
                : $defaults['enabled'],
            'lines' => array_slice($lines ?: $defaults['lines'], 0, 3),
            'opacity' => min(40, max(5, (int) ($settings['opacity'] ?? $defaults['opacity']))),
            'density' => min(8, max(1, (int) ($settings['density'] ?? $defaults['density']))),
        ];
    }

    public static function render(string $template, array $values): string
    {
        return strtr($template, [
            '{site_name}' => (string) ($values['site_name'] ?? ''),
            '{user_id}' => (string) ($values['user_id'] ?? ''),
            '{username}' => (string) ($values['username'] ?? ''),
            '{email}' => (string) ($values['email'] ?? ''),
            '{session_id}' => (string) ($values['session_id'] ?? ''),
            '{exam_title}' => (string) ($values['exam_title'] ?? ''),
        ]);
    }
}
