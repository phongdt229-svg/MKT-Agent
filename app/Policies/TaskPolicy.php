<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function view(User $user, Task $task): bool
    {
        return $user->hasPermission('tasks.view_all')
            || $task->isAssignedTo($user)
            || (int) $task->created_by === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('tasks.manage');
    }

    public function update(User $user, Task $task): bool
    {
        return $user->hasPermission('tasks.manage')
            || ($user->hasPermission('tasks.update_own') && $task->isAssignedTo($user));
    }

    /** Đổi trạng thái: người quản lý hoặc người được giao. */
    public function transition(User $user, Task $task): bool
    {
        return $this->update($user, $task);
    }

    public function assign(User $user, Task $task): bool
    {
        return $user->hasPermission('tasks.manage');
    }

    /** Giao Agent thực hiện / nghiệm thu kết quả của Agent: người quản lý nhiệm vụ. */
    public function execute(User $user, Task $task): bool
    {
        return $user->hasPermission('tasks.manage') && $task->assignee_type === 'agent';
    }

    public function review(User $user, Task $task): bool
    {
        return $user->hasPermission('tasks.manage');
    }

    public function comment(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }
}
