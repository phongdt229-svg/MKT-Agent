<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\SocialPost;
use App\Models\Task;
use App\Models\VideoProject;
use App\Support\OfficeTheme;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Lịch nội dung theo tháng: video & bài đăng ảnh/chữ hẹn giờ / đã đăng, deadline nhiệm vụ, chiến dịch bắt đầu / kết thúc,
 * và các ngày lễ / sự kiện marketing Việt Nam (kể cả âm lịch) để lên kế hoạch sớm.
 */
class CalendarController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $tz = 'Asia/Ho_Chi_Minh';
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('month')) ? $request->query('month') : now($tz)->format('Y-m');
        $first = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', $tz)->startOfDay();
        $gridFrom = $first->startOfWeek(CarbonImmutable::MONDAY);
        $gridTo = $first->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);
        $today = now($tz)->format('Y-m-d');

        $items = [];
        $push = function (string $date, array $item) use (&$items) {
            $items[$date][] = $item;
        };

        foreach (OfficeTheme::eventsBetween($gridFrom, $gridTo) as $e) {
            $push($e['date'], ['type' => 'holiday', 'icon' => $e['icon'], 'label' => $e['name'], 'url' => null, 'time' => null]);
        }

        if ($user->hasPermission('studio.produce') || $user->hasPermission('approvals.decide')) {
            $inRange = fn ($q) => $q->whereBetween('scheduled_at', [$gridFrom->utc(), $gridTo->endOfDay()->utc()])
                ->orWhereBetween('published_at', [$gridFrom->utc(), $gridTo->endOfDay()->utc()]);
            $cols = ['id', 'title', 'status', 'scheduled_at', 'published_at'];
            $videos = VideoProject::query()->where($inRange)->get($cols)
                ->concat(SocialPost::query()->where($inRange)->where('status', '!=', 'rejected')->get($cols));
            foreach ($videos as $v) {
                $url = $v instanceof SocialPost ? route('posts.show', $v) : route('studio.show', $v);
                if ($v->status === 'published' && $v->published_at) {
                    $at = $v->published_at->setTimezone($tz);
                    $push($at->format('Y-m-d'), ['type' => 'published', 'icon' => '📣', 'label' => $v->title, 'url' => $url, 'time' => $at->format('H:i')]);
                } elseif ($v->scheduled_at) {
                    $at = $v->scheduled_at->setTimezone($tz);
                    [$type, $icon] = match ($v->status) {
                        'scheduled' => ['scheduled', '⏰'],
                        'publish_failed' => ['failed', '⚠️'],
                        'awaiting_manual' => ['scheduled', '✋'],
                        default => ['planned', '📝'], // chưa duyệt: dự kiến đăng
                    };
                    $push($at->format('Y-m-d'), ['type' => $type, 'icon' => $icon, 'label' => $v->title, 'url' => $url, 'time' => $at->format('H:i')]);
                }
            }
        }

        $tasks = Task::visibleTo($user)->whereNotNull('due_at')->where('status', '!=', 'cancelled')
            ->whereBetween('due_at', [$gridFrom->utc(), $gridTo->endOfDay()->utc()])->get(['id', 'title', 'status', 'due_at']);
        foreach ($tasks as $t) {
            $at = $t->due_at->setTimezone($tz);
            $done = $t->status === 'done';
            $push($at->format('Y-m-d'), ['type' => $done ? 'task-done' : ($t->isOverdue() ? 'task-overdue' : 'task'), 'icon' => $done ? '✔️' : '📌',
                'label' => $t->title, 'url' => route('tasks.show', $t), 'time' => $at->format('H:i')]);
        }

        if ($user->hasPermission('campaigns.view')) {
            $campaigns = Campaign::query()->where(fn ($q) => $q->whereBetween('start_at', [$gridFrom->toDateString(), $gridTo->toDateString()])
                ->orWhereBetween('end_at', [$gridFrom->toDateString(), $gridTo->toDateString()]))->get(['id', 'name', 'start_at', 'end_at']);
            foreach ($campaigns as $c) {
                if ($c->start_at && $c->start_at->betweenIncluded($gridFrom, $gridTo)) {
                    $push($c->start_at->format('Y-m-d'), ['type' => 'campaign', 'icon' => '🚀', 'label' => 'Bắt đầu: '.$c->name, 'url' => route('campaigns.show', $c), 'time' => null]);
                }
                if ($c->end_at && $c->end_at->betweenIncluded($gridFrom, $gridTo)) {
                    $push($c->end_at->format('Y-m-d'), ['type' => 'campaign', 'icon' => '🏁', 'label' => 'Kết thúc: '.$c->name, 'url' => route('campaigns.show', $c), 'time' => null]);
                }
            }
        }

        // Thứ tự trong ngày: ngày lễ trước, rồi theo giờ
        foreach ($items as &$list) {
            usort($list, fn ($a, $b) => [$a['type'] !== 'holiday', $a['time'] ?? '99'] <=> [$b['type'] !== 'holiday', $b['time'] ?? '99']);
        }
        unset($list);

        $weeks = [];
        for ($d = $gridFrom; $d <= $gridTo; $d = $d->addDay()) {
            $weeks[intdiv($gridFrom->diffInDays($d), 7)][] = $d;
        }

        // Dịp lễ sắp tới (90 ngày) — gợi ý lên kế hoạch chiến dịch sớm
        $todayDate = CarbonImmutable::parse($today, $tz);
        $upcoming = array_slice(array_values(array_filter(
            OfficeTheme::eventsBetween($todayDate, $todayDate->addDays(90)),
            fn ($e) => $e['key'] !== 'lunar' || in_array($e['name'], ['Rằm tháng Giêng', 'Lễ Vu Lan'], true),
        )), 0, 8);

        return view('calendar.index', [
            'first' => $first, 'weeks' => $weeks, 'items' => $items, 'today' => $today,
            'prev' => $first->subMonth()->format('Y-m'), 'next' => $first->addMonth()->format('Y-m'),
            'upcoming' => array_map(fn ($e) => $e + ['days' => (int) $todayDate->diffInDays(CarbonImmutable::parse($e['date'], $tz))], $upcoming),
            'canPlan' => $user->hasPermission('ai.plan'),
        ]);
    }
}
