<?php

namespace App\Mail;

use App\Models\Feedback;
use App\Support\BrandAssets;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Short admin notification. Deliberately omits the submitter's name and email.
 */
class FeedbackReceivedMail extends Mailable
{
    public function __construct(public Feedback $feedback) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New feedback ('.$this->feedback->rating.'/5) | DocuMind AI'
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.feedback-received', with: [
            'rating' => $this->feedback->rating,
            'categoryLabel' => config('feedback.categories')[$this->feedback->category] ?? $this->feedback->category,
            'body' => $this->feedback->message,
            'hasContact' => filled($this->feedback->email),
            'registered' => $this->feedback->user_id !== null,
            'inboxUrl' => rtrim((string) config('app.url'), '/').'/dashboard?tab=feedback',
            'logoUrl' => BrandAssets::emailLogoUrl(),
        ]);
    }
}
