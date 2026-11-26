<?php

namespace App\Http\Controllers;

use App\Models\VideoFeedback;
use Illuminate\Http\Request;

class VideoFeedbackController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'account_id' => 'required|integer|exists:accounts,id',
            'device_id' => 'required|string|max:64',
            'session_id' => 'nullable|string|max:64',
            'helpful' => 'required|boolean',
            // Optional: Q1 is saved on its own first, the rest may follow.
            'rating' => 'nullable|integer|between:1,5',
            'improvement' => 'nullable|string|max:2000',
        ], [
            'helpful.required' => 'Please tell us whether the video was helpful.',
            'rating.between' => 'Please choose a rating from 1 to 5.',
        ]);

        $feedback = VideoFeedback::updateOrCreate(
            ['account_id' => $data['account_id'], 'device_id' => $data['device_id']],
            [
                'session_id' => $data['session_id'] ?? null,
                'viewer_id' => $request->user()?->id,
                'helpful' => $data['helpful'],
                'rating' => $data['rating'],
                'improvement' => filled($data['improvement'] ?? null) ? trim($data['improvement']) : null,
            ],
        );

        return response()->json([
            'saved' => true,
            'updated' => ! $feedback->wasRecentlyCreated,
        ]);
    }
}
