<?php

namespace App\Mail;

use App\Support\BrandAssets;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The workspace invitation. The recipient is always the address that was
 * submitted in the invite form; it is set by the caller, never here.
 */
class WorkspaceInvitationMail extends Mailable
{
    public function __construct(
        public string $inviterName,
        public string $workspaceName,
        public string $role,
        public string $invitationUrl,
        public string $token
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'You are invited to join '.$this->workspaceName.' | DocuMind AI'
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.workspace-invitation',
            with: ['logoUrl' => BrandAssets::emailLogoUrl()]
        );
    }
}
