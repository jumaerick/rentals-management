<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\VideoAnalytic;
use App\Services\VideoAnalyticsReport;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VideoAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        config(['video-analytics.bucket_size' => 10, 'video-analytics.completion_threshold' => 0.9]);
        $this->account = Account::factory()->create();
    }

    private function beat(array $overrides = [])
    {
        return $this->postJson(route('video.analytics.track'), array_merge([
            'account_id' => $this->account->id,
            'session_id' => 'session-1',
            'device_id' => 'device-1',
            'delta' => 10,
            'current_time' => 10,
            'duration' => 100,
            'buckets' => [0],
        ], $overrides));
    }

    public function test_heartbeats_accumulate_into_one_session(): void
    {
        $this->beat()->assertNoContent();
        $this->beat(['delta' => 10, 'current_time' => 20, 'buckets' => [0, 1]])->assertNoContent();

        $this->assertSame(1, VideoAnalytic::count());
        $a = VideoAnalytic::first();
        $this->assertSame(20, $a->seconds_watched);
        $this->assertSame(20, $a->last_position);
        $this->assertSame([0, 1], $a->watched_buckets);
        $this->assertFalse($a->completed);
        $this->assertSame('device-1', $a->device_id);
        $this->assertSame(now()->toDateString(), $a->view_date->toDateString());
    }

    public function test_drop_off_tracks_where_the_viewer_left_not_the_furthest_point(): void
    {
        $this->beat(['current_time' => 80]);  // seeked ahead
        $this->beat(['current_time' => 30]);  // went back, then left

        $a = VideoAnalytic::first();
        $this->assertSame(80, $a->max_position);
        $this->assertSame(30, $a->last_position);
    }

    public function test_completion_requires_actually_watching_ninety_percent(): void
    {
        // Seeking straight to the end does not complete.
        $this->beat(['current_time' => 100, 'buckets' => [0, 9]]);
        $this->assertFalse(VideoAnalytic::first()->completed);

        // Watching 9 of 10 segments does.
        $this->beat(['current_time' => 100, 'buckets' => range(1, 7)]);
        $this->assertTrue(VideoAnalytic::first()->completed);
    }

    public function test_out_of_range_buckets_are_ignored_and_missing_optional_fields_are_fine(): void
    {
        $this->beat(['buckets' => [0, 50, 999]])->assertNoContent();
        $this->assertSame([0], VideoAnalytic::first()->watched_buckets);

        $payload = ['account_id' => $this->account->id, 'session_id' => 's2', 'device_id' => 'd',
            'delta' => 1, 'current_time' => 1, 'duration' => 100];
        $this->postJson(route('video.analytics.track'), $payload)->assertNoContent();
    }

    public function test_invalid_payloads_are_rejected(): void
    {
        $this->beat(['delta' => 500])->assertUnprocessable();
        $this->beat(['account_id' => 999999])->assertUnprocessable();
        $this->beat(['device_id' => null])->assertUnprocessable();
        $this->assertSame(0, VideoAnalytic::count());
    }

    public function test_report_aggregates_plays_unique_viewers_completion_and_retention(): void
    {
        // Same device, two plays today -> 2 plays, 1 unique viewer.
        $this->beat(['session_id' => 'a', 'device_id' => 'phone', 'delta' => 60, 'current_time' => 100, 'buckets' => range(0, 9)]);
        $this->beat(['session_id' => 'b', 'device_id' => 'phone', 'delta' => 20, 'current_time' => 20, 'buckets' => [0, 1]]);
        // Another device.
        $this->beat(['session_id' => 'c', 'device_id' => 'laptop', 'delta' => 40, 'current_time' => 40, 'buckets' => range(0, 3)]);

        $report = new VideoAnalyticsReport($this->account);
        $s = $report->summary();

        $this->assertSame(3, $s['plays']);
        $this->assertSame(2, $s['unique_viewers']);
        $this->assertSame(120, $s['total_seconds_watched']);
        $this->assertSame(1, $s['completed_plays']);
        $this->assertSame(33.3, $s['completion_rate']);
        $this->assertSame(30, $s['avg_drop_off_seconds']); // (20 + 40) / 2

        $retention = $report->retention();
        $this->assertCount(10, $retention);
        $this->assertSame(100.0, $retention[0]['percent']);
        $this->assertSame(66.7, $retention[2]['percent']);
        $this->assertSame(33.3, $retention[9]['percent']);
    }

    public function test_video_streams_with_range_support(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/demo.mp4', str_repeat('x', 1000));

        $this->get(route('accounts.video', $this->account), ['Range' => 'bytes=0-99'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-99/1000');

        $this->get(route('accounts.watch', $this->account))
            ->assertOk()
            ->assertSee('data-va-track-url', false);
    }
}
