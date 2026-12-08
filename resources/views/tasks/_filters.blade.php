<form class="card filters" method="GET">
    <div><label for="f-q">Từ khóa</label><input id="f-q" type="text" name="q" value="{{ request('q') }}" placeholder="Tiêu đề, mô tả"></div>
    <div><label for="f-campaign">Chiến dịch</label>
        <select id="f-campaign" name="campaign_id"><option value="">Tất cả</option>
            @foreach($campaigns as $c)<option value="{{ $c->id }}" @selected((string) request('campaign_id') === (string) $c->id)>{{ $c->name }}</option>@endforeach
        </select></div>
    @unless($hideStatus ?? false)
    <div><label for="f-status">Trạng thái</label>
        <select id="f-status" name="status"><option value="">Tất cả</option>
            @foreach(\App\Models\Task::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach
        </select></div>
    @endunless
    <div><label for="f-priority">Ưu tiên</label>
        <select id="f-priority" name="priority"><option value="">Tất cả</option>
            @foreach(\App\Models\Task::PRIORITIES as $k => $v)<option value="{{ $k }}" @selected(request('priority') === $k)>{{ $v }}</option>@endforeach
        </select></div>
    <div><label for="f-assignee">Phụ trách</label>
        <select id="f-assignee" name="assignee"><option value="">Tất cả</option><option value="none" @selected(request('assignee') === 'none')>(chưa giao)</option>
            <optgroup label="Nhân viên">@foreach($users as $u)<option value="user:{{ $u->id }}" @selected(request('assignee') === 'user:'.$u->id)>{{ $u->name }}</option>@endforeach</optgroup>
            <optgroup label="Agent">@foreach($agents as $a)<option value="agent:{{ $a->id }}" @selected(request('assignee') === 'agent:'.$a->id)>{{ $a->name }}</option>@endforeach</optgroup>
        </select></div>
    <div><label for="f-due">Hạn</label>
        <select id="f-due" name="due"><option value="">Tất cả</option>
            <option value="overdue" @selected(request('due') === 'overdue')>Quá hạn</option>
            <option value="today" @selected(request('due') === 'today')>Hôm nay</option>
            <option value="week" @selected(request('due') === 'week')>7 ngày tới</option>
        </select></div>
    <button class="btn btn-secondary">Lọc</button>
    <a class="btn btn-secondary" href="{{ url()->current() }}">Xóa lọc</a>
</form>
