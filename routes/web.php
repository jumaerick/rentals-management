<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\VideoAnalyticsController;
use App\Http\Controllers\VideoFeedbackController;

// Route::get('/', function () {
//     return view('welcome');
// });

Route::get('/', [PageController::class, 'index']);

Route::post('/enquiryStore', [PageController::class, 'enquiryStore'])->name('enquiry.store');

// Video analytics (prototype)
Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
Route::post('/accounts', [AccountController::class, 'store'])->name('accounts.store');
Route::put('/accounts/{account}/video', [AccountController::class, 'updateVideo'])->name('accounts.video.update');
Route::post('/video-analytics/track', [VideoAnalyticsController::class, 'track'])
    ->middleware('throttle:120,1')
    ->name('video.analytics.track');
Route::post('/video-analytics/feedback', [VideoFeedbackController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('video.feedback.store');
Route::get('/accounts/{account}/watch', [VideoAnalyticsController::class, 'watch'])->name('accounts.watch');
Route::get('/accounts/{account}/video', [VideoAnalyticsController::class, 'stream'])->name('accounts.video');
