<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFeedbackRequest;
use App\Jobs\SendFeedbackNotification;
use App\Models\Feedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class FeedbackController extends Controller
{
    /**
     * Public endpoint (guests and signed-in users). CSRF-protected by the web
     * middleware group and rate limited by the "feedback" limiter.
     */
    public function store(StoreFeedbackRequest $request): JsonResponse
    {
        $success = fn (int $status = 201) => response()->json([
            'message' => 'Thank you for your feedback! Your input helps us improve DocuMind AI.',
        ], $status);

        // Spam: a bot that filled the hidden field gets a normal-looking
        // answer and nothing is stored.
        if ($request->filled('website')) {
            return $success();
        }

        $data = $request->validated();

        // Spam: identical text from the same client within 10 minutes.
        $fingerprint = 'feedback:dup:'.sha1($request->ip().'|'.$data['message']);
        if (! Cache::add($fingerprint, 1, now()->addMinutes(10))) {
            return $success();
        }

        $feedback = new Feedback(collect($data)->only(
            ['name', 'email', 'rating', 'category', 'message']
        )->all());
        $feedback->user_id = $request->user()?->id;
        $feedback->status = 'new';
        $feedback->save();

        // The submission is already persisted. A notification problem must
        // never reach the visitor or roll anything back.
        try {
            if (config('feedback.notification_email')) {
                SendFeedbackNotification::dispatch($feedback->id);
            }
        } catch (Throwable $e) {
            Log::warning('feedback.notification_dispatch_failed', [
                'feedback_id' => $feedback->id,
                'exception' => $e::class,
            ]);
        }

        return $success();
    }
}
