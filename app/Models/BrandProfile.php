<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** Hồ sơ thương hiệu của tổ chức (1 bản/tổ chức). */
class BrandProfile extends Model
{
    use BelongsToOrganization;

    /** Các trường dạng danh sách (mỗi dòng 1 mục trên form). */
    public const LISTS = ['dos', 'donts', 'banned_words', 'approved_claims', 'hashtags'];

    protected $fillable = [
        'organization_id', 'name', 'tagline', 'description', 'voice', 'audience',
        'dos', 'donts', 'banned_words', 'approved_claims', 'hashtags', 'website', 'contact', 'updated_by',
    ];

    protected function casts(): array
    {
        return array_fill_keys(self::LISTS, 'array');
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isEmpty(): bool
    {
        foreach (['name', 'tagline', 'description', 'voice', 'audience', 'website', 'contact'] as $f) {
            if (filled($this->{$f})) {
                return false;
            }
        }
        foreach (self::LISTS as $f) {
            if (! empty($this->{$f})) {
                return false;
            }
        }

        return true;
    }
}
