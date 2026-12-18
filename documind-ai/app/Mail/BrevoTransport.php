<?php

namespace App\Mail;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

/**
 * Sends mail through Brevo's HTTPS API (POST /v3/smtp/email).
 *
 * Hosts such as Render Free block outbound SMTP ports; HTTPS on 443 works.
 * Error messages thrown from here are safe to log and show: they carry the
 * HTTP status and Brevo's short error code only, never the API key, the
 * recipients, the message body or the provider's free text.
 */
class BrevoTransport extends AbstractTransport
{
    /** Statuses worth one more attempt (rate limit and transient gateway errors). */
    private const RETRYABLE = [429, 502, 503, 504];

    public function __construct(
        private ?string $key,
        private string $endpoint = 'https://api.brevo.com/v3/smtp/email',
        private int $timeout = 10,
        private int $attempts = 2
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if ($this->key === null || trim($this->key) === '') {
            throw new TransportException('Brevo API key is not configured.');
        }

        $response = $this->post($this->payload($message));

        if (! $response->successful()) {
            $code = $this->errorCode($response);

            Log::warning('mail.brevo_failed', [
                'http_status' => $response->status(),
                'code' => $code,
            ]);

            throw new TransportException(
                'Brevo API request failed (HTTP '.$response->status().($code ? ', '.$code : '').').'
            );
        }

        $id = $response->json('messageId');

        if (is_string($id) && $id !== '') {
            $message->setMessageId($id);
        }
    }

    private function post(array $payload): Response
    {
        $response = null;

        for ($attempt = 1; $attempt <= max(1, $this->attempts); $attempt++) {
            try {
                $response = Http::acceptJson()
                    ->withHeaders(['api-key' => $this->key])
                    ->connectTimeout(5)
                    ->timeout($this->timeout)
                    ->post($this->endpoint, $payload);
            } catch (ConnectionException) {
                Log::warning('mail.brevo_unreachable', ['attempt' => $attempt]);

                if ($attempt >= $this->attempts) {
                    throw new TransportException('Brevo API is unreachable.');
                }

                continue;
            }

            if (! in_array($response->status(), self::RETRYABLE, true)) {
                break;
            }
        }

        return $response;
    }

    /** @return array<string, mixed> */
    private function payload(SentMessage $message): array
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());

        $from = $email->getFrom()[0] ?? null;

        if (! $from) {
            throw new TransportException('The message has no sender.');
        }

        $payload = [
            'sender' => $this->address($from),
            'to' => array_map($this->address(...), $email->getTo()),
            'subject' => (string) $email->getSubject(),
        ];

        foreach (['cc' => $email->getCc(), 'bcc' => $email->getBcc(), 'replyTo' => $email->getReplyTo()] as $key => $list) {
            if ($list === []) {
                continue;
            }

            $payload[$key] = $key === 'replyTo'
                ? $this->address($list[0])
                : array_map($this->address(...), $list);
        }

        $html = $email->getHtmlBody();
        $text = $email->getTextBody();

        if ($html !== null && $html !== '') {
            $payload['htmlContent'] = (string) $html;
        }

        if ($text !== null && $text !== '') {
            $payload['textContent'] = (string) $text;
        }

        if (! isset($payload['htmlContent']) && ! isset($payload['textContent'])) {
            throw new TransportException('The message has no content.');
        }

        $attachments = [];

        foreach ($email->getAttachments() as $part) {
            $attachments[] = [
                'name' => $part->getFilename() ?: 'attachment',
                'content' => base64_encode($part->getBody()),
            ];
        }

        if ($attachments !== []) {
            $payload['attachment'] = $attachments;
        }

        return $payload;
    }

    /** @return array{email: string, name?: string} */
    private function address(Address $address): array
    {
        return array_filter([
            'email' => $address->getAddress(),
            'name' => $address->getName(),
        ], fn ($value) => $value !== '');
    }

    /** Brevo error codes look like "unauthorized" or "invalid_parameter". */
    private function errorCode(Response $response): ?string
    {
        $code = $response->json('code');

        return is_string($code) && preg_match('/^[a-z_]{3,40}$/', $code) ? $code : null;
    }

    public function __toString(): string
    {
        return 'brevo+api://api.brevo.com';
    }
}
