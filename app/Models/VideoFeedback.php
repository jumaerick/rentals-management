<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VideoFeedback extends Model
{
    protected $table = 'video_feedback';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'helpful' => 'boolean',
            'rating' => 'integer',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
