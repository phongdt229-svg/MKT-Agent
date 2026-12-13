<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

/** Một file trong thư viện (ảnh, video, tài liệu). File lưu riêng tư; xem/tải qua route media.file. */
class MediaAsset extends Model
{
    use BelongsToOrganization;

    public const KINDS = ['image' => 'Ảnh', 'video' => 'Video', 'document' => 'Tài liệu'];

    protected $fillable = [
        'organization_id', 'uploaded_by', 'campaign_id', 'attachable_type', 'attachable_id',
        'kind', 'title', 'disk', 'path', 'original_name', 'mime', 'size', 'width', 'height', 'duration',
    ];

    protected function casts(): array
    {
        return ['size' => 'integer', 'width' => 'integer', 'height' => 'integer', 'duration' => 'float'];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function displayName(): string
    {
        return $this->title ?: $this->original_name;
    }

    public function url(bool $download = false): string
    {
        return route('media.file', ['media' => $this->id] + ($download ? ['download' => 1] : []));
    }

    public function absolutePath(): string
    {
        return Storage::disk($this->disk)->path($this->path);
    }

    public function exists(): bool
    {
        return Storage::disk($this->disk)->exists($this->path);
    }

    public function icon(): string
    {
        return match ($this->kind) {
            'image' => '🖼️',
            'video' => '🎞️',
            default => match (strtolower(pathinfo($this->original_name, PATHINFO_EXTENSION))) {
                'pdf' => '📕', 'xls', 'xlsx', 'csv' => '📊', 'ppt', 'pptx' => '📙', 'doc', 'docx' => '📘', default => '📄',
            },
        };
    }

    public function humanSize(): string
    {
        $b = $this->size;

        return match (true) {
            $b >= 1024 ** 2 => number_format($b / 1024 ** 2, 1).' MB',
            $b >= 1024 => number_format($b / 1024).' KB',
            default => $b.' B',
        };
    }
}
