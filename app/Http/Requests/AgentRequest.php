<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AgentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('agents.manage');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->capabilities)) {
            $this->merge(['capabilities' => array_values(array_filter(array_map('trim', explode(',', $this->capabilities))))]);
        }
        foreach (['input_schema', 'output_schema'] as $f) {
            if (is_string($this->$f)) {
                $raw = trim($this->$f);
                $decoded = $raw === '' ? null : json_decode($raw, true);
                $this->merge([$f => $raw === '' ? null : ($decoded ?? '__invalid__')]);
            }
        }
        if ($this->has('enabled')) {
            $this->merge(['enabled' => $this->boolean('enabled')]);
        }
        if ($this->input('provider_id') === '') {
            $this->merge(['provider_id' => null]);
        }
    }

    public function rules(): array
    {
        $partial = $this->isMethod('patch') || $this->isMethod('put') ? 'sometimes|' : '';
        $org = $this->user()->organization_id;

        return [
            'name' => $partial.'required|string|max:120',
            'code' => [$partial ? 'prohibited' : 'required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('agents', 'code')->where('organization_id', $org)],
            'role' => $partial.'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'system_instructions' => 'nullable|string|max:50000',
            'provider_id' => ['nullable', 'integer', Rule::exists('ai_providers', 'id')->where('organization_id', $org)],
            'model' => 'nullable|string|max:100',
            'input_schema' => 'nullable|array',
            'output_schema' => 'nullable|array',
            'capabilities' => 'nullable|array|max:30',
            'capabilities.*' => 'string|max:60',
            'enabled' => 'sometimes|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'input_schema.array' => 'Input schema phải là JSON hợp lệ.',
            'output_schema.array' => 'Output schema phải là JSON hợp lệ.',
            'code.regex' => 'Mã chỉ gồm chữ thường, số và dấu gạch dưới, bắt đầu bằng chữ.',
        ];
    }
}
