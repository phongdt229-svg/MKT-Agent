<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Đầu vào AI Manager (PLAN §6.3, API_SPECIFICATION §5). */
class PlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('ai.plan');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->channels)) {
            $this->merge(['channels' => array_values(array_filter(array_map('trim', explode(',', $this->channels))))]);
        }
        // Form web gửi budget_amount; API gửi budget.amount
        if ($this->filled('budget_amount') && ! $this->has('budget')) {
            $this->merge(['budget' => ['amount' => $this->budget_amount, 'currency' => $this->input('budget_currency', 'VND')]]);
        }
        if ($this->filled('period_start') || $this->filled('period_end')) {
            $this->merge(['period' => ['start' => $this->period_start, 'end' => $this->period_end]]);
        }
        if ($this->input('campaign_id') === '') {
            $this->merge(['campaign_id' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'campaign_id' => ['nullable', 'integer', Rule::exists('campaigns', 'id')->where('organization_id', $this->user()->organization_id)],
            'objective' => 'required|string|min:10|max:3000',
            'product' => 'nullable|string|max:3000',
            'target_audience' => 'nullable|string|max:2000',
            'market' => 'nullable|string|max:500',
            'channels' => 'nullable|array|max:20',
            'channels.*' => 'string|max:50',
            'budget' => 'nullable|array',
            'budget.amount' => 'nullable|numeric|min:0',
            'budget.currency' => 'nullable|string|size:3',
            'period' => 'nullable|array',
            'period.start' => 'nullable|date',
            'period.end' => 'nullable|date|after_or_equal:period.start',
            'kpis' => 'nullable|string|max:2000',
            'brand_notes' => 'nullable|string|max:5000',
            'constraints' => 'nullable|string|max:2000',
        ];
    }

    /** Chỉ giữ các trường đầu vào có giá trị. */
    public function planInput(): array
    {
        return array_filter(
            $this->safe()->only(array_keys($this->rules())),
            fn ($v) => $v !== null && $v !== '' && $v !== [],
        );
    }
}
