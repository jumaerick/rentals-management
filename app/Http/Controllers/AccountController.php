<?php

namespace App\Http\Controllers;

use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Prototype admin page: create accounts and attach/replace their video.
 */
class AccountController extends Controller
{
    private const VIDEO_RULES = 'required|file|mimetypes:video/mp4,video/webm,video/quicktime|max:512000'; // 500 MB

    public function index()
    {
        return view('accounts.index', [
            'accounts' => Account::withCount('videoAnalytics')->latest()->get(),
            'uploadLimit' => $this->uploadLimit(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'video' => self::VIDEO_RULES,
        ]);

        $account = Account::create([
            'name' => $data['name'],
            'video_path' => $request->file('video')->store('videos', 'public'),
        ]);

        return redirect()->route('accounts.index')
            ->with('status', "Created \"{$account->name}\" with its video.");
    }

    public function updateVideo(Request $request, Account $account)
    {
        $request->validate(['video' => self::VIDEO_RULES]);

        $old = $account->video_path;
        $account->update(['video_path' => $request->file('video')->store('videos', 'public')]);

        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return redirect()->route('accounts.index')
            ->with('status', "Replaced the video for \"{$account->name}\".");
    }

    /** The effective max upload size, which is the smaller of PHP's two limits. */
    private function uploadLimit(): string
    {
        $bytes = fn (string $v) => (int) $v * match (strtoupper(substr(trim($v), -1))) {
            'G' => 1024 ** 3, 'M' => 1024 ** 2, 'K' => 1024, default => 1,
        };

        $limits = array_filter([$bytes(ini_get('upload_max_filesize')), $bytes(ini_get('post_max_size'))]);

        return $limits ? round(min($limits) / 1024 ** 2).' MB' : 'unlimited';
    }
}
