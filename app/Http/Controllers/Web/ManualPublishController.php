<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PostMetric;
use App\Models\SocialPost;
use App\Models\VideoProject;
use App\Services\Studio\ManualPublishService;
use Illuminate\Http\Request;

class ManualPublishController extends Controller
{
    public function __construct(private ManualPublishService $manual) {}

    public function post(Request $request, SocialPost $post)
    {
        $this->mark($request, $post);

        return redirect()->route('posts.show', $post)->with('success', 'Đã ghi nhận bài đã đăng.');
    }

    public function video(Request $request, VideoProject $video)
    {
        $this->mark($request, $video);

        return redirect()->route('studio.show', $video)->with('success', 'Đã ghi nhận video đã đăng.');
    }

    public function postMetrics(Request $request, SocialPost $post)
    {
        $this->metrics($request, $post);

        return redirect()->to(route('posts.show', $post).'#metrics')->with('success', 'Đã lưu số liệu.');
    }

    public function videoMetrics(Request $request, VideoProject $video)
    {
        $this->metrics($request, $video);

        return redirect()->to(route('studio.show', $video).'#metrics')->with('success', 'Đã lưu số liệu.');
    }

    private function metrics(Request $request, SocialPost|VideoProject $item): void
    {
        $user = $request->user();
        abort_unless($user->hasPermission('studio.produce') || $user->hasPermission('approvals.decide'), 403);
        $rules = array_fill_keys(PostMetric::COUNTERS, 'nullable|integer|min:0|max:1000000000');
        $this->manual->saveMetrics($item, $request->validate($rules));
    }

    private function mark(Request $request, SocialPost|VideoProject $item): void
    {
        $user = $request->user();
        abort_unless($user->hasPermission('studio.produce') || $user->hasPermission('approvals.decide'), 403);
        $data = $request->validate(['post_url' => 'nullable|url:https|max:500'], [], ['post_url' => 'link bài đăng']);
        $this->manual->markPublished($item, $data['post_url'] ?? null);
    }
}
