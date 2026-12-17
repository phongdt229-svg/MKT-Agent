<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\MediaAsset;
use App\Models\SocialPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Lưu file tải lên vào thư viện. Tên file trên đĩa do server tạo (không dùng tên người dùng gửi),
 * loại file xác định theo đuôi + MIME thật của nội dung, lưu riêng tư theo tổ chức.
 */
class MediaService
{
    /** Loại (image|video|document) của file nếu được phép, null nếu không. */
    public static function kindOf(UploadedFile $file): ?string
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $mime = (string) $file->getMimeType(); // đoán theo nội dung file, không tin header trình duyệt
        foreach (config('media.types') as $kind => $exts) {
            if (! in_array($ext, $exts, true)) {
                continue;
            }
            $ok = match ($kind) {
                'image' => str_starts_with($mime, 'image/') && $mime !== 'image/svg+xml',
                'video' => str_starts_with($mime, 'video/') || $mime === 'application/octet-stream',
                default => ! str_starts_with($mime, 'text/html') && ! str_contains($mime, 'php') && ! str_contains($mime, 'javascript'),
            };

            return $ok ? $kind : null;
        }

        return null;
    }

    /** Luật validate cho ô upload (mảng files[]). */
    public static function rules(?string $onlyKind = null): array
    {
        $kinds = $onlyKind ? [$onlyKind] : array_keys(config('media.types'));
        $exts = collect($kinds)->flatMap(fn ($k) => config("media.types.{$k}"))->implode(',');
        $maxKb = collect($kinds)->map(fn ($k) => config("media.max_kb.{$k}"))->max();

        return ['file', 'extensions:'.$exts, 'max:'.$maxKb];
    }

    public function store(UploadedFile $file, User $user, array $attrs = [], ?string $onlyKind = null): MediaAsset
    {
        $kind = self::kindOf($file);
        if (! $kind || ($onlyKind && $kind !== $onlyKind)) {
            throw new BusinessRuleException('File "'.$file->getClientOriginalName().'" không đúng loại cho phép'.($onlyKind ? ' ('.MediaAsset::KINDS[$onlyKind].')' : '').'.', 'MEDIA_TYPE_NOT_ALLOWED', 422);
        }
        $maxKb = config("media.max_kb.{$kind}");
        if ($file->getSize() > $maxKb * 1024) {
            throw new BusinessRuleException('File "'.$file->getClientOriginalName().'" vượt dung lượng tối đa '.round($maxKb / 1024).' MB cho '.mb_strtolower(MediaAsset::KINDS[$kind]).'.', 'MEDIA_TOO_LARGE', 422);
        }

        $disk = config('media.disk');
        $ext = strtolower($file->getClientOriginalExtension());
        $dir = sprintf('media/%d/%s', $user->organization_id, now()->format('Y/m'));
        $path = $file->storeAs($dir, Str::uuid().'.'.$ext, $disk);
        if (! $path) {
            throw new BusinessRuleException('Không lưu được file, vui lòng thử lại.', 'MEDIA_STORE_FAILED', 500);
        }

        $meta = $this->probe($kind, (string) $file->getRealPath()); // đọc từ file tạm: disk có thể là kho đám mây
        $asset = MediaAsset::create([
            'organization_id' => $user->organization_id,
            'uploaded_by' => $user->id,
            'kind' => $kind,
            'disk' => $disk,
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
        ] + $meta + array_filter([
            'title' => isset($attrs['title']) ? mb_substr(trim((string) $attrs['title']), 0, 200) : null,
            'campaign_id' => $attrs['campaign_id'] ?? null,
        ]));
        if (($attrs['attach_to'] ?? null) instanceof Model) {
            $asset->attachable()->associate($attrs['attach_to'])->save();
        }
        AuditLogger::log('media.uploaded', $asset, ['kind' => $kind, 'size' => $asset->size]);

        return $asset;
    }

    public function delete(MediaAsset $asset, User $user): void
    {
        if ((int) $asset->uploaded_by !== $user->id && ! $user->hasPermission('campaigns.manage')) {
            throw new BusinessRuleException('Chỉ người tải lên hoặc quản lý mới xóa được file này.', 'MEDIA_DELETE_FORBIDDEN', 403);
        }
        $inUse = SocialPost::query()->whereNotIn('status', ['published', 'rejected'])->get(['id', 'media_ids'])
            ->first(fn ($p) => in_array($asset->id, $p->media_ids ?? [], true));
        if ($inUse) {
            throw new BusinessRuleException('Ảnh đang được dùng trong bài đăng #'.$inUse->id.' chưa đăng. Hãy bỏ ảnh khỏi bài trước khi xóa.', 'MEDIA_IN_USE', 409);
        }
        Storage::disk($asset->disk)->delete($asset->path);
        AuditLogger::log('media.deleted', $asset, ['name' => $asset->original_name]);
        $asset->delete();
    }

    /** Kích thước ảnh; độ dài + kích thước video (cần ffprobe, không có thì bỏ qua). */
    private function probe(string $kind, string $absolute): array
    {
        if ($kind === 'image') {
            $size = @getimagesize($absolute);

            return $size ? ['width' => $size[0], 'height' => $size[1]] : [];
        }
        if ($kind === 'video') {
            return self::probeVideo($absolute);
        }

        return [];
    }

    /** @return array{duration?: float, width?: int, height?: int} */
    public static function probeVideo(string $absolute): array
    {
        $ffprobe = config('studio.video.ffprobe', 'ffprobe');
        try {
            $p = new Process([$ffprobe, '-v', 'error', '-select_streams', 'v:0', '-show_entries', 'stream=width,height:format=duration', '-of', 'json', $absolute]);
            $p->setTimeout(20);
            $p->run();
            if (! $p->isSuccessful()) {
                return [];
            }
            $j = json_decode($p->getOutput(), true) ?: [];
        } catch (\Throwable) {
            return [];
        }

        return array_filter([
            'duration' => isset($j['format']['duration']) ? round((float) $j['format']['duration'], 2) : null,
            'width' => $j['streams'][0]['width'] ?? null,
            'height' => $j['streams'][0]['height'] ?? null,
        ], fn ($v) => $v !== null);
    }
}
