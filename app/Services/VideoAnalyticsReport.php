<?php

namespace App\Services;

use App\Models\Account;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates an account's playback sessions. Kept separate from any UI so the
 * future dashboard can reuse it as-is.
 */
class VideoAnalyticsReport
{
    public function __construct(
        private Account $account,
        private ?Carbon $from = null,
        private ?Carbon $to = null,
    ) {}

    private function sessions(): Builder
    {
        return $this->account->videoAnalytics()->getQuery()
            ->when($this->from, fn ($q) => $q->whereDate('view_date', '>=', $this->from))
            ->when($this->to, fn ($q) => $q->whereDate('view_date', '<=', $this->to));
    }

    public function summary(): array
    {
        $plays = $this->sessions()->count();
        $completed = $this->sessions()->where('completed', true)->count();

        // Unique viewers = distinct device per day.
        $uniqueViewers = DB::query()
            ->fromSub($this->sessions()->select('device_id', 'view_date')->distinct()->toBase(), 'd')
            ->count();

        return [
            'plays' => $plays,
            'unique_viewers' => $uniqueViewers,
            'total_seconds_watched' => (int) $this->sessions()->sum('seconds_watched'),
            'avg_seconds_watched' => (int) round($this->sessions()->avg('seconds_watched') ?? 0),
            'completed_plays' => $completed,
            'completion_rate' => $plays > 0 ? round($completed / $plays * 100, 1) : 0.0,
            // Average exit point of viewers who did NOT finish.
            'avg_drop_off_seconds' => (int) round($this->sessions()->where('completed', false)->avg('last_position') ?? 0),
            'duration' => (int) $this->sessions()->max('duration'),
        ];
    }

    /**
     * Viewer feedback: helpfulness, star ratings and improvement comments.
     */
    public function feedback(int $latestComments = 10): array
    {
        $query = fn () => $this->account->videoFeedback()->getQuery()
            ->when($this->from, fn ($q) => $q->whereDate('updated_at', '>=', $this->from))
            ->when($this->to, fn ($q) => $q->whereDate('updated_at', '<=', $this->to));

        $responses = $query()->count();
        $helpful = $query()->where('helpful', true)->count();
        $ratings = $query()->whereNotNull('rating')->count();
        $distribution = $query()->whereNotNull('rating')
            ->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating');

        return [
            'responses' => $responses,   // everyone who answered Q1
            'ratings' => $ratings,       // of those, how many also gave stars
            'helpful' => $helpful,
            'not_helpful' => $responses - $helpful,
            'helpful_rate' => $responses > 0 ? round($helpful / $responses * 100, 1) : 0.0,
            'avg_rating' => round((float) ($query()->avg('rating') ?? 0), 2),
            'rating_distribution' => collect(range(1, 5))->mapWithKeys(fn ($r) => [$r => (int) ($distribution[$r] ?? 0)])->all(),
            'latest_comments' => $query()->whereNotNull('improvement')->latest('updated_at')->limit($latestComments)
                ->get(['rating', 'helpful', 'improvement', 'updated_at'])
                ->map(fn ($f) => [
                    'rating' => $f->rating, // may be null
                    'helpful' => $f->helpful,
                    'comment' => $f->improvement,
                    'date' => $f->updated_at->toDateString(),
                ])->all(),
        ];
    }

    /**
     * Retention curve: for each segment, the % of plays that actually watched it.
     *
     * @return array<int, array{start: int, end: int, viewers: int, percent: float}>
     */
    public function retention(): array
    {
        $bucketSize = max(1, (int) config('video-analytics.bucket_size'));
        $duration = (int) $this->sessions()->max('duration');
        $plays = $this->sessions()->count();

        if ($duration === 0 || $plays === 0) {
            return [];
        }

        $totalBuckets = (int) ceil($duration / $bucketSize);
        $counts = array_fill(0, $totalBuckets, 0);

        // Fine for a prototype. At scale, pre-aggregate per day in a queued job instead.
        foreach ($this->sessions()->select('watched_buckets')->cursor() as $session) {
            foreach ($session->watched_buckets ?? [] as $b) {
                if (isset($counts[$b])) {
                    $counts[$b]++;
                }
            }
        }

        return collect($counts)->map(fn ($viewers, $b) => [
            'start' => $b * $bucketSize,
            'end' => min(($b + 1) * $bucketSize, $duration),
            'viewers' => $viewers,
            'percent' => round($viewers / $plays * 100, 1),
        ])->all();
    }
}
