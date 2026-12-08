<?php

namespace App\Http\Requests;

use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // kiểm tra bằng TaskPolicy trong controller
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('assignee')) { // form web gửi "user:5" / "agent:2"
            [$type, $id] = array_pad(explode(':', (string) $this->assignee, 2), 2, null);
            $this->merge(['assignee_type' => $type ?: null, 'assignee_id' => $id ?: null]);
        }
        if ($this->has('requires_deliverable')) {
            $this->merge(['requires_deliverable' => $this->boolean('requires_deliverable')]);
        }
        foreach (['campaign_id', 'parent_id', 'due_at', 'estimated_minutes'] as $f) {
            if ($this->input($f) === '') {
                $this->merge([$f => null]);
            }
        }
    }

    public function rules(): array
    {
        $partial = $this->isMethod('patch') || $this->isMethod('put') ? 'sometimes|' : '';

        return [
            'title' => $partial.'required|string|max:255',
            'description' => 'nullable|string|max:10000',
            'campaign_id' => 'nullable|integer',
            'parent_id' => 'nullable|integer',
            'assignee_type' => ['nullable', Rule::in(['user', 'agent'])],
            'assignee_id' => 'nullable|required_with:assignee_type|integer',
            'priority' => ['sometimes', Rule::in(array_keys(Task::PRIORITIES))],
            'status' => ['sometimes', Rule::in(['backlog', 'todo'])], // trạng thái khởi tạo
            'due_at' => 'nullable|date',
            'estimated_minutes' => 'nullable|integer|min:0|max:100000',
            'requires_deliverable' => 'sometimes|boolean',
            'result_summary' => 'nullable|string|max:10000',
            'result_url' => 'nullable|url|max:255',
        ];
    }
}
