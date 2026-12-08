<?php

namespace App\Services;

use App\Models\AiProvider;
use App\Models\User;

class ProviderService
{
    public function create(User $user, array $data): AiProvider
    {
        $provider = AiProvider::create(array_merge($data, ['created_by' => $user->id, 'updated_by' => $user->id]));
        AuditLogger::log('provider.created', $provider, ['name' => $provider->name, 'type' => $provider->type, 'has_key' => $provider->hasApiKey()]);

        return $provider;
    }

    /**
     * Cập nhật cấu hình. API key chỉ thay khi gửi giá trị mới (không bao giờ trả về).
     *
     * @return array{provider: AiProvider, warnings: list<string>}
     */
    public function update(AiProvider $provider, User $user, array $data): array
    {
        if (array_key_exists('api_key', $data) && ($data['api_key'] === null || $data['api_key'] === '')) {
            unset($data['api_key']);
        }

        $provider->fill($data);
        $provider->updated_by = $user->id;
        $fields = array_keys($provider->getDirty());
        $keyRotated = in_array('api_key', $fields, true);
        $provider->save();

        $warnings = [];
        // Quy tắc: khi vô hiệu hóa Provider phải kiểm tra Agent đang phụ thuộc.
        if (in_array('enabled', $fields, true) && ! $provider->enabled) {
            $dependents = $provider->agents()->where('enabled', true)->pluck('name');
            if ($dependents->isNotEmpty()) {
                $warnings[] = 'Các Agent sau đang dùng Provider này và sẽ không chạy được: '.$dependents->implode(', ');
            }
        }

        AuditLogger::log('provider.updated', $provider, [
            'fields' => array_values(array_diff($fields, ['api_key', 'api_key_last4', 'updated_by'])),
            'key_rotated' => $keyRotated,
        ]);

        return ['provider' => $provider, 'warnings' => $warnings];
    }
}
