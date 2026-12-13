@php
    $colors = [
        // task
        'backlog' => '', 'todo' => 'badge-blue', 'in_progress' => 'badge-purple', 'review' => 'badge-amber',
        'done' => 'badge-green', 'blocked' => 'badge-red', 'cancelled' => '',
        // campaign
        'draft' => '', 'planning' => 'badge-blue', 'active' => 'badge-green', 'paused' => 'badge-amber',
        'completed' => 'badge-green', 'archived' => '',
        // ai run
        'queued' => '', 'running' => 'badge-purple', 'succeeded' => 'badge-green', 'failed' => 'badge-red', 'timeout' => 'badge-red',
        // plan / approval
        'generating' => 'badge-purple', 'pending_approval' => 'badge-amber', 'pending' => 'badge-amber',
        'changes_requested' => 'badge-purple', 'approved' => 'badge-green', 'rejected' => 'badge-red',
        // video
        'scripting' => 'badge-purple', 'script_ready' => 'badge-blue', 'rendering' => 'badge-purple',
        'publishing' => 'badge-purple', 'awaiting_manual' => 'badge-amber', 'published' => 'badge-green', 'publish_failed' => 'badge-red',
    ];
@endphp
<span class="badge {{ $colors[$value] ?? '' }}">{{ $label ?? $value }}</span>
