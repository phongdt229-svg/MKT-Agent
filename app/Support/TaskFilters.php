<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/** TSK-10: lọc theo chiến dịch, người phụ trách, trạng thái, ưu tiên, hạn và từ khóa (allowlist). */
class TaskFilters
{
    public static function apply(Builder $query, array $params): Builder
    {
        if (! empty($params['campaign_id'])) {
            $query->where('campaign_id', (int) $params['campaign_id']);
        }
        if (! empty($params['status'])) {
            $query->whereIn('status', (array) $params['status']);
        }
        if (! empty($params['priority'])) {
            $query->where('priority', $params['priority']);
        }
        if (! empty($params['assignee'])) { // "user:5", "agent:2", "none"
            if ($params['assignee'] === 'none') {
                $query->whereNull('assignee_type');
            } else {
                [$type, $id] = array_pad(explode(':', $params['assignee'], 2), 2, null);
                $query->where('assignee_type', $type)->where('assignee_id', (int) $id);
            }
        }
        if (! empty($params['due'])) {
            match ($params['due']) {
                'overdue' => $query->where('due_at', '<', now())->whereNotIn('status', ['done', 'cancelled']),
                'today' => $query->whereBetween('due_at', [now()->startOfDay(), now()->endOfDay()]),
                'week' => $query->whereBetween('due_at', [now()->startOfDay(), now()->addDays(7)->endOfDay()]),
                default => null,
            };
        }
        if (! empty($params['q'])) {
            $q = '%'.$params['q'].'%';
            $query->where(fn ($w) => $w->where('title', 'like', $q)->orWhere('description', 'like', $q));
        }

        $sort = in_array($params['sort'] ?? '', ['due_at', 'priority', 'created_at', 'title'], true) ? $params['sort'] : 'id';
        $dir = ($params['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sort, $dir);
    }
}
