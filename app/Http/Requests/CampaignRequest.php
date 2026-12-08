<?php

namespace App\Http\Requests;

use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('campaigns.manage');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->channels)) {
            $this->merge(['channels' => array_values(array_filter(array_map('trim', explode(',', $this->channels))))]);
        }
    }

    public function rules(): array
    {
        $partial = $this->isMethod('patch') ? 'sometimes|' : '';

        return [
            'name' => $partial.'required|string|max:255',
            'objective' => 'nullable|string|max:5000',
            'target_audience' => 'nullable|string|max:2000',
            'channels' => 'nullable|array|max:20',
            'channels.*' => 'string|max:50',
            'budget' => 'nullable|numeric|min:0|max:999999999999',
            'currency' => 'nullable|string|size:3',
            'start_at' => 'nullable|date',
            'end_at' => 'nullable|date|after_or_equal:start_at',
            'status' => ['sometimes', Rule::in(array_keys(Campaign::STATUSES))],
            'owner_id' => ['nullable', Rule::exists('users', 'id')->where('organization_id', $this->user()->organization_id)],
        ];
    }
}
