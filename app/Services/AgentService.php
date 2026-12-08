<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Agent;
use App\Models\AiProvider;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AgentService
{
    public function create(User $user, array $data): Agent
    {
        $this->assertProvider($data['provider_id'] ?? null);

        return DB::transaction(function () use ($user, $data) {
            $agent = Agent::create(array_merge($data, [
                'version' => 1, 'created_by' => $user->id, 'updated_by' => $user->id,
            ]));
            $agent->versions()->create(['version' => 1, 'snapshot' => $agent->snapshot(), 'created_by' => $user->id]);
            AuditLogger::log('agent.created', $agent, ['code' => $agent->code]);

            return $agent;
        });
    }

    /** Đổi cấu hình nghiệp vụ → tăng version và lưu snapshot để truy vết AI Run. */
    public function update(Agent $agent, User $user, array $data): Agent
    {
        unset($data['code']); // mã định danh không đổi
        if (array_key_exists('provider_id', $data)) {
            $this->assertProvider($data['provider_id']);
        }

        return DB::transaction(function () use ($agent, $user, $data) {
            $agent->fill($data);
            $changed = array_values(array_intersect(array_keys($agent->getDirty()), Agent::VERSIONED_FIELDS));
            $enabledChanged = $agent->isDirty('enabled');

            if ($changed) {
                $agent->version++;
            }
            $agent->updated_by = $user->id;
            $agent->save();

            if ($changed) {
                $agent->versions()->create(['version' => $agent->version, 'snapshot' => $agent->snapshot(), 'created_by' => $user->id]);
            }
            if ($changed || $enabledChanged) {
                AuditLogger::log('agent.updated', $agent, ['fields' => $changed, 'enabled' => $agent->enabled, 'version' => $agent->version]);
            }

            return $agent;
        });
    }

    private function assertProvider(?int $providerId): void
    {
        if ($providerId && ! AiProvider::whereKey($providerId)->exists()) {
            throw new BusinessRuleException('Provider không tồn tại.', 'INVALID_PROVIDER');
        }
    }
}
