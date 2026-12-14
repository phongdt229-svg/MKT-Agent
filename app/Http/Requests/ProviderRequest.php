<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('providers.manage');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->models)) {
            $this->merge(['models' => array_values(array_filter(array_map('trim', explode(',', $this->models))))]);
        }
        if ($this->has('enabled')) {
            $this->merge(['enabled' => $this->boolean('enabled')]);
        }
    }

    public function rules(): array
    {
        $partial = $this->isMethod('patch') || $this->isMethod('put') ? 'sometimes|' : '';

        return [
            'name' => $partial.'required|string|max:120',
            'type' => [$partial.'required', Rule::in(array_keys(config('ai.provider_types')))],
            'base_url' => 'nullable|url|max:255',
            'default_model' => $partial.'required|string|max:100',
            'fallback_model' => 'nullable|string|max:100|different:default_model',
            'models' => 'nullable|array|max:30',
            'models.*' => 'string|max:100',
            'api_key' => 'nullable|string|max:500',
            'timeout_seconds' => 'nullable|integer|min:5|max:900',
            'enabled' => 'sometimes|boolean',
        ];
    }
}
