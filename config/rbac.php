<?php

/*
|--------------------------------------------------------------------------
| Role-based access control
|--------------------------------------------------------------------------
| Ma trận quyền theo docs/SECURITY_PERMISSION.md và mục 8 của
| docs/MARKETING_AI_PROJECT_PLAN.md. Quyền luôn được kiểm tra ở backend.
*/

return [
    'permissions' => [
        'users.manage' => 'Quản lý người dùng và vai trò',
        'campaigns.view' => 'Xem chiến dịch',
        'campaigns.manage' => 'Tạo/sửa/đóng chiến dịch',
        'brand.manage' => 'Sửa hồ sơ thương hiệu, sản phẩm, giá và ưu đãi',
        'tasks.view_all' => 'Xem mọi nhiệm vụ trong tổ chức',
        'tasks.manage' => 'Tạo, sửa, phân công nhiệm vụ',
        'tasks.update_own' => 'Cập nhật nhiệm vụ được giao',
        'providers.view' => 'Xem AI Provider',
        'providers.manage' => 'Cấu hình AI Provider và API key',
        'agents.view' => 'Xem Agent',
        'agents.manage' => 'Thêm/sửa/bật/tắt Agent',
        'ai.plan' => 'Gửi yêu cầu AI Manager lập kế hoạch',
        'studio.produce' => 'Sản xuất video và bài đăng: viết kịch bản/caption, làm phim AI, gửi duyệt đăng fanpage',
        'media.manage' => 'Tải file lên thư viện (ảnh, video, tài liệu)',
        'approvals.decide' => 'Phê duyệt / từ chối đề xuất',
        'audit.view' => 'Xem Audit Log',
        'reports.view' => 'Xem báo cáo usage/chi phí',
    ],

    'roles' => [
        'admin' => [
            'label' => 'Quản trị hệ thống',
            'permissions' => ['*'],
        ],
        'manager' => [
            'label' => 'Marketing Manager',
            'permissions' => [
                'campaigns.view', 'campaigns.manage', 'brand.manage',
                'tasks.view_all', 'tasks.manage', 'tasks.update_own',
                'providers.view', 'agents.view', 'agents.manage',
                'ai.plan', 'studio.produce', 'media.manage', 'approvals.decide', 'audit.view', 'reports.view',
            ],
        ],
        'team_leader' => [
            'label' => 'Team Leader',
            'permissions' => [
                'campaigns.view', 'campaigns.manage', 'brand.manage',
                'tasks.view_all', 'tasks.manage', 'tasks.update_own',
                'agents.view', 'ai.plan', 'studio.produce', 'media.manage',
            ],
        ],
        'marketer' => [
            'label' => 'Nhân viên Marketing',
            'permissions' => ['campaigns.view', 'tasks.update_own', 'ai.plan', 'studio.produce', 'media.manage'],
        ],
        'reviewer' => [
            'label' => 'Người phê duyệt',
            'permissions' => ['campaigns.view', 'tasks.view_all', 'approvals.decide'],
        ],
        'auditor' => [
            'label' => 'Kiểm toán',
            'permissions' => ['campaigns.view', 'tasks.view_all', 'audit.view', 'reports.view'],
        ],
    ],
];
