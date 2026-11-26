<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Account extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'video_path'];

    public function videoAnalytics(): HasMany
    {
        return $this->hasMany(VideoAnalytic::class);
    }

    public function videoFeedback(): HasMany
    {
        return $this->hasMany(VideoFeedback::class);
    }

    public function videoUrl(): ?string
    {
        if (! $this->video_path) {
            return null;
        }

        return config('video-analytics.stream_via_php')
            ? route('accounts.video', $this)
            : Storage::disk('public')->url($this->video_path);
    }
}
