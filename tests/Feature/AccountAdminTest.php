<?php

namespace Tests\Feature;

use App\Models\Account;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Storage::fake('public');
    }

    public function test_index_lists_accounts_with_watch_links(): void
    {
        $account = Account::factory()->create(['name' => 'Acme Ltd']);

        $this->get(route('accounts.index'))
            ->assertOk()
            ->assertSee('Acme Ltd')
            ->assertSee(route('accounts.watch', $account), false);
    }

    public function test_creating_an_account_stores_its_video(): void
    {
        $this->post(route('accounts.store'), [
            'name' => 'New Co',
            'video' => UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4'),
        ])->assertRedirect(route('accounts.index'));

        $account = Account::firstWhere('name', 'New Co');
        $this->assertNotNull($account->video_path);
        Storage::disk('public')->assertExists($account->video_path);
    }

    public function test_replacing_a_video_deletes_the_old_file(): void
    {
        Storage::disk('public')->put('videos/old.mp4', 'old');
        $account = Account::factory()->create(['video_path' => 'videos/old.mp4']);

        $this->put(route('accounts.video.update', $account), [
            'video' => UploadedFile::fake()->create('new.mp4', 500, 'video/mp4'),
        ])->assertRedirect(route('accounts.index'));

        Storage::disk('public')->assertMissing('videos/old.mp4');
        Storage::disk('public')->assertExists($account->fresh()->video_path);
    }

    public function test_non_video_uploads_are_rejected(): void
    {
        $this->from(route('accounts.index'))->post(route('accounts.store'), [
            'name' => 'Bad',
            'video' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('video');

        $this->assertSame(0, Account::count());
    }
}
