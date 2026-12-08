<?php

namespace App\Services\Ai;

use App\Models\Task;

/**
 * Phân tích và chuẩn hóa kế hoạch do AI trả về theo cấu trúc thống nhất
 * (PLAN §6.4). Không tin tưởng đầu ra: mọi trường đều được kiểm tra/ép kiểu.
 */
class PlanNormalizer
{
    public const MAX_TASKS = 30;

    /**
     * @param  list<string>  $allowedAgentCodes
     *
     * @throws ProviderException
     */
    public static function fromText(string $text, array $allowedAgentCodes): array
    {
        $data = self::decode($text);
        if (! is_array($data)) {
            throw new ProviderException('AI trả về dữ liệu không đúng định dạng JSON.', 'INVALID_OUTPUT');
        }

        return self::normalize($data, $allowedAgentCodes);
    }

    /** @param  list<string>  $allowedAgentCodes */
    public static function normalize(array $data, array $allowedAgentCodes): array
    {
        $tasks = [];
        foreach (array_slice((array) ($data['tasks'] ?? []), 0, self::MAX_TASKS) as $task) {
            if (! is_array($task) || trim((string) ($task['title'] ?? '')) === '') {
                continue;
            }
            $agent = (string) ($task['agent_code'] ?? '');
            $priority = (string) ($task['priority'] ?? 'normal');
            $tasks[] = [
                'title' => mb_substr(trim((string) $task['title']), 0, 255),
                'description' => self::str($task['description'] ?? ''),
                'agent_code' => in_array($agent, $allowedAgentCodes, true) ? $agent : null,
                'priority' => array_key_exists($priority, Task::PRIORITIES) ? $priority : 'normal',
                'due_in_days' => self::intOrNull($task['due_in_days'] ?? null, 0, 365),
                'estimated_minutes' => self::intOrNull($task['estimated_minutes'] ?? null, 0, 100000),
            ];
        }

        if ($tasks === []) {
            throw new ProviderException('Kế hoạch AI trả về không có nhiệm vụ hợp lệ nào.', 'INVALID_OUTPUT');
        }

        $budget = is_array($data['budget'] ?? null) ? $data['budget'] : [];

        return [
            'summary' => self::str($data['summary'] ?? ''),
            'assumptions' => self::strList($data['assumptions'] ?? []),
            'target_audience' => self::str($data['target_audience'] ?? ''),
            'key_messages' => self::strList($data['key_messages'] ?? []),
            'channels' => self::strList($data['channels'] ?? []),
            'phases' => array_values(array_map(fn ($p) => [
                'name' => self::str($p['name'] ?? ''),
                'duration_days' => self::intOrNull($p['duration_days'] ?? null, 0, 3650),
                'goals' => self::str($p['goals'] ?? ''),
            ], array_filter((array) ($data['phases'] ?? []), 'is_array'))),
            'tasks' => $tasks,
            'budget' => [
                'amount' => is_numeric($budget['amount'] ?? null) ? (float) $budget['amount'] : null,
                'currency' => mb_substr(self::str($budget['currency'] ?? 'VND'), 0, 3) ?: 'VND',
                'notes' => self::str($budget['notes'] ?? ''),
            ],
            'kpis' => array_values(array_map(fn ($k) => [
                'name' => self::str($k['name'] ?? ''),
                'target' => self::str($k['target'] ?? ''),
                'measurement' => self::str($k['measurement'] ?? ''),
            ], array_filter((array) ($data['kpis'] ?? []), 'is_array'))),
            'risks' => self::strList($data['risks'] ?? []),
            'questions' => self::strList($data['questions'] ?? []),
        ];
    }

    /** Lấy JSON từ văn bản (chấp nhận code fence hoặc văn bản thừa quanh JSON). */
    private static function decode(string $text): mixed
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*(.+?)```/s', $text, $m)) {
            $text = trim($m[1]);
        }
        $data = json_decode($text, true);
        if (is_array($data)) {
            return $data;
        }
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start !== false && $end > $start) {
            return json_decode(substr($text, $start, $end - $start + 1), true);
        }

        return null;
    }

    private static function str(mixed $v): string
    {
        return is_scalar($v) ? trim((string) $v) : '';
    }

    private static function strList(mixed $v): array
    {
        return array_values(array_filter(array_map(fn ($i) => self::str($i), (array) $v), fn ($s) => $s !== ''));
    }

    private static function intOrNull(mixed $v, int $min, int $max): ?int
    {
        return is_numeric($v) ? max($min, min($max, (int) $v)) : null;
    }
}
