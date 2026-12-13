<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Admin đặt hạn mức chi tiêu AI theo tháng của tổ chức. */
class BudgetController extends Controller
{
    public function update(Request $request)
    {
        Gate::authorize('users.manage');
        $data = $request->validate([
            'ai_monthly_budget_usd' => 'nullable|numeric|min:0|max:1000000',
            'budget_alert_percent' => 'required|integer|min:10|max:99',
        ], [], ['ai_monthly_budget_usd' => 'hạn mức tháng', 'budget_alert_percent' => 'ngưỡng cảnh báo']);

        $org = $request->user()->organization;
        $old = $org->only('ai_monthly_budget_usd', 'budget_alert_percent');
        $org->update($data);
        // Đổi hạn mức → cho phép cảnh báo lại theo mức mới
        $org->forceFill(['budget_alert_state' => null])->save();
        AuditLogger::log('budget.updated', $org, ['old' => $old, 'new' => $data]);

        return redirect()->to(route('reports.usage').'#budget')->with('success', 'Đã lưu ngân sách AI.');
    }
}
