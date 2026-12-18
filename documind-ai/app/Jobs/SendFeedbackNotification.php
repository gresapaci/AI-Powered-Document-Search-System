<?php

namespace App\Jobs;

use App\Mail\FeedbackReceivedMail;
use App\Models\Feedback;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails the platform administrator about a stored submission. Runs after the
 * feedback is saved; failures are logged without personal data and never
 * affect the stored record.
 */
class SendFeedbackNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $feedbackId) {}

    public function backoff(): int
    {
        return 60;
    }

    public function handle(): void
    {
        $recipient = config('feedback.notification_email');
        $feedback = Feedback::find($this->feedbackId);

        if (! $recipient || ! $feedback) {
            return;
        }

        try {
            Mail::to($recipient)->send(new FeedbackReceivedMail($feedback));
        } catch (Throwable $e) {
            Log::warning('feedback.notification_failed', [
                'feedback_id' => $this->feedbackId,
                'exception' => $e::class,
            ]);
            // Not rethrown: the feedback is safely stored and an email
            // problem must not surface as an error to anyone.
        }
    }
}
