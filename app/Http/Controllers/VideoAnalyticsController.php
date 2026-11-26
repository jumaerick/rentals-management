<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\VideoAnalytic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VideoAnalyticsController extends Controller
{
    /**
     * Prototype viewing page for an account's video.
     */
    public function watch(Account $account)
    {
        abort_unless($account->video_path, 404, 'This account has no video attached.');

        return view('video-analytics.watch', ['account' => $account]);
    }

    /**
     * Serve the account's video with HTTP Range support (so seeking works under
     * `php artisan serve`). In production prefer letting Nginx serve /storage.
     */
    public function stream(Account $account)
    {
        $disk = Storage::disk('public');

        abort_unless($account->video_path && $disk->exists($account->video_path), 404);

        return response()->file($disk->path($account->video_path), [
            'Content-Type' => $disk->mimeType($account->video_path) ?: 'video/mp4',
        ]);
    }

    /**
     * Heartbeat endpoint hit by navigator.sendBeacon() from the player.
     */
    public function track(Request $request)
    {
        $data = $request->validate([
            'account_id' => 'required|integer|exists:accounts,id',
            'session_id' => 'required|string|max:64',
            'device_id' => 'required|string|max:64',
            'delta' => 'required|integer|min:0|max:60',
            'current_time' => 'required|integer|min:0',
            'duration' => 'required|integer|min:0|max:86400',
            'buckets' => 'array|max:500',
            'buckets.*' => 'integer|min:0',
        ]);

        $bucketSize = max(1, (int) config('video-analytics.bucket_size'));
        $threshold = (float) config('video-analytics.completion_threshold');
        $viewerId = $request->user()?->id;
        $now = now();

        DB::transaction(function () use ($data, $bucketSize, $threshold, $viewerId, $now) {
            // Create the session row if this is its first beacon. insertOrIgnore is
            // race-safe against the unique (account_id, session_id) key.
            VideoAnalytic::query()->insertOrIgnore([
                'account_id' => $data['account_id'],
                'session_id' => $data['session_id'],
                'device_id' => $data['device_id'],
                'viewer_id' => $viewerId,
                'view_date' => $now->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Lock the row so concurrent beacons for one session can't lose updates.
            $analytic = VideoAnalytic::query()
                ->where('account_id', $data['account_id'])
                ->where('session_id', $data['session_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $analytic->viewer_id ??= $viewerId;

            if ($data['duration'] > 0) {
                $analytic->duration = $data['duration'];
            }

            $analytic->seconds_watched += $data['delta'];
            $analytic->max_position = max($analytic->max_position, $data['current_time']);
            $analytic->last_position = $data['current_time'];

            $totalBuckets = $analytic->duration > 0 ? (int) ceil($analytic->duration / $bucketSize) : 0;

            $buckets = collect($analytic->watched_buckets ?? [])
                ->merge($data['buckets'] ?? [])
                ->map(fn ($b) => (int) $b)
                ->filter(fn ($b) => $totalBuckets === 0 || $b < $totalBuckets)
                ->unique()
                ->sort()
                ->values()
                ->all();

            $analytic->watched_buckets = $buckets;

            // Completion = enough of the video was genuinely played (sticky once reached).
            if ($totalBuckets > 0 && count($buckets) / $totalBuckets >= $threshold) {
                $analytic->completed = true;
            }

            $analytic->save();
        });

        return response()->noContent();
    }
}
