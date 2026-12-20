<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bir blogun Tumblr'a bir gönderimi (App\Services\Tumblr). post_id boşsa gönderilemedi (error'da sebebi).
 */
class TumblrPost extends Model
{
    protected $fillable = ['blog_id', 'post_id', 'manual', 'error'];

    protected function casts(): array
    {
        return ['manual' => 'boolean'];
    }

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    public function scopeSent(Builder $query): void
    {
        $query->whereNotNull('post_id');
    }

    public function scopeFailed(Builder $query): void
    {
        $query->whereNull('post_id');
    }

    public function url(): ?string
    {
        $blog = Setting::get('tumblr_blog');

        return $this->post_id && $blog ? 'https://www.tumblr.com/'.$blog.'/'.$this->post_id : null;
    }
}
