<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FileAttributes;

/**
 * Dung lượng đang dùng trên kho đám mây (R2) của video và Thư viện file, so với hạn mức miễn phí.
 * Liệt kê toàn bộ file nên lưu tạm 10 phút; bấm "Làm mới" hoặc sau khi xóa / chuyển file thì tính lại.
 */
class CloudUsage
{
    private const CACHE_KEY = 'cloud-usage';

    /** null nếu cả video và Thư viện đều đang lưu trên ổ cứng server. */
    public static function summary(bool $fresh = false): ?array
    {
        $disks = array_values(array_unique(array_filter([VideoStorage::diskName(), (string) config('media.disk')], fn ($d) => VideoStorage::isCloud($d))));
        if ($disks === []) {
            return null;
        }
        if ($fresh) {
            self::forget();
        }

        return Cache::remember(self::CACHE_KEY, 600, function () use ($disks) {
            $groups = ['studio' => 0, 'media' => 0, 'other' => 0];
            $files = 0;
            $seen = [];
            foreach ($disks as $disk) {
                $bucket = config("filesystems.disks.{$disk}.bucket").'|'.config("filesystems.disks.{$disk}.endpoint");
                if (isset($seen[$bucket])) {
                    continue; // video và Thư viện dùng chung bucket: chỉ đếm một lần
                }
                $seen[$bucket] = true;
                foreach (Storage::disk($disk)->getDriver()->listContents('', true) as $item) {
                    if (! $item instanceof FileAttributes) {
                        continue;
                    }
                    $top = strtok($item->path(), '/');
                    $groups[isset($groups[$top]) ? $top : 'other'] += (int) $item->fileSize();
                    $files++;
                }
            }
            $total = array_sum($groups);
            $freeBytes = (float) config('studio.cloud_free_gb', 10) * 1024 ** 3;

            return [
                'bytes' => $total, 'files' => $files, 'groups' => $groups,
                'free_gb' => (float) config('studio.cloud_free_gb', 10),
                'percent' => $freeBytes > 0 ? round($total / $freeBytes * 100, 1) : 0,
                'checked_at' => now()->toIso8601String(),
            ];
        });
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public static function human(int|float $bytes): string
    {
        return $bytes >= 1024 ** 3
            ? number_format($bytes / 1024 ** 3, 2, ',', '.').' GB'
            : number_format($bytes / 1024 ** 2, 1, ',', '.').' MB';
    }
}
