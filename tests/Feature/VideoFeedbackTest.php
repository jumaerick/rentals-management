<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\VideoFeedback;
use App\Services\VideoAnalyticsReport;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VideoFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->account = Account::factory()->create();
    }

    private function submit(array $overrides = [])
    {
        return $this->postJson(route('video.feedback.store'), array_merge([
            'account_id' => $this->account->id,
            'device_id' => 'device-1',
            'session_id' => 'session-1',
            'helpful' => true,
            'rating' => 4,
            'improvement' => 'Add captions',
        ], $overrides));
    }

    public function test_feedback_is_saved(): void
    {
        $this->submit()->assertOk()->assertJson(['saved' => true, 'updated' => false]);

        $f = VideoFeedback::sole();
        $this->assertTrue($f->helpful);
        $this->assertSame(4, $f->rating);
        $this->assertSame('Add captions', $f->improvement);
        $this->assertSame('session-1', $f->session_id);
    }

    public function test_resubmitting_from_the_same_device_updates_instead_of_duplicating(): void
    {
        $this->submit();
        $this->submit(['helpful' => false, 'rating' => 2, 'improvement' => '   '])
            ->assertOk()->assertJson(['updated' => true]);

        $f = VideoFeedback::sole();
        $this->assertFalse($f->helpful);
        $this->assertSame(2, $f->rating);
        $this->assertNull($f->improvement); // blank comment stored as null
    }

    public function test_helpful_is_required_and_rating_must_be_1_to_5(): void
    {
        $this->submit(['helpful' => null])->assertJsonValidationErrors('helpful');
        $this->submit(['rating' => 6])->assertJsonValidationErrors('rating');
        $this->submit(['rating' => 0])->assertJsonValidationErrors('rating');
        $this->submit(['improvement' => str_repeat('x', 2001)])->assertJsonValidationErrors('improvement');
        $this->assertSame(0, VideoFeedback::count());
    }

    public function test_improvement_is_optional(): void
    {
        $this->submit(['improvement' => null])->assertOk();
        $this->assertNull(VideoFeedback::sole()->improvement);
    }

    public function test_one_tap_helpful_answer_is_saved_then_completed_later(): void
    {
        // Step 1: only Q1.
        $this->submit(['rating' => null, 'improvement' => null])->assertOk();
        $this->assertNull(VideoFeedback::sole()->rating);

        // Step 2: same viewer adds stars and a comment.
        $this->submit(['rating' => 5, 'improvement' => 'Loved it'])->assertOk()->assertJson(['updated' => true]);
        $f = VideoFeedback::sole();
        $this->assertSame(5, $f->rating);
        $this->assertSame('Loved it', $f->improvement);
    }

    public function test_report_summarises_feedback(): void
    {
        $this->submit(['device_id' => 'a', 'helpful' => true, 'rating' => 5, 'improvement' => 'Great']);
        $this->submit(['device_id' => 'b', 'helpful' => true, 'rating' => 4, 'improvement' => null]);
        $this->submit(['device_id' => 'c', 'helpful' => false, 'rating' => 1, 'improvement' => 'Too long']);
        $this->submit(['device_id' => 'd', 'helpful' => false, 'rating' => null, 'improvement' => null]); // Q1 only

        $f = (new VideoAnalyticsReport($this->account))->feedback();

        $this->assertSame(4, $f['responses']);
        $this->assertSame(3, $f['ratings']);
        $this->assertSame(2, $f['helpful']);
        $this->assertSame(50.0, $f['helpful_rate']);
        $this->assertSame(3.33, $f['avg_rating']);
        $this->assertSame([1 => 1, 2 => 0, 3 => 0, 4 => 1, 5 => 1], $f['rating_distribution']);
        $this->assertCount(2, $f['latest_comments']);
    }

    public function test_watch_page_shows_the_three_questions(): void
    {
        $this->get(route('accounts.watch', $this->account))
            ->assertOk()
            ->assertSee('Was this video helpful?')
            ->assertSee('How would you rate this video?')
            ->assertSee('What could we improve?');
    }
}
