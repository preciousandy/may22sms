<?php

namespace App\Mail\Transports;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

class ResendTransport extends AbstractTransport
{
    protected string $apiKey;

    protected string $endpoint;

    public function __construct(string $apiKey, string $endpoint = 'https://api.resend.com/emails')
    {
        parent::__construct();

        $this->apiKey = trim($apiKey);
        $this->endpoint = $endpoint;
    }

    protected function doSend(SentMessage $message): void
    {
        if ($this->apiKey === '') {
            throw new TransportException('Resend API key is not configured. Set RESEND_API_KEY in your .env file.');
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $envelope = $message->getEnvelope();

        $fromAddresses = $email->getFrom();
        $from = ! empty($fromAddresses)
            ? $this->formatAddress($fromAddresses[0])
            : $this->formatAddress($envelope->getSender());

        $to = array_map(fn (Address $a) => $this->formatAddress($a), $email->getTo());
        if (empty($to)) {
            $to = array_map(fn (Address $a) => $this->formatAddress($a), $envelope->getRecipients());
        }

        $payload = [
            'from' => $from,
            'to' => array_values($to),
            'subject' => (string) ($email->getSubject() ?? ''),
        ];

        $cc = array_map(fn (Address $a) => $this->formatAddress($a), $email->getCc());
        if (! empty($cc)) {
            $payload['cc'] = array_values($cc);
        }

        $bcc = array_map(fn (Address $a) => $this->formatAddress($a), $email->getBcc());
        if (! empty($bcc)) {
            $payload['bcc'] = array_values($bcc);
        }

        $replyTo = array_map(fn (Address $a) => $this->formatAddress($a), $email->getReplyTo());
        if (! empty($replyTo)) {
            $payload['reply_to'] = count($replyTo) === 1 ? $replyTo[0] : array_values($replyTo);
        }

        $htmlBody = $email->getHtmlBody();
        if (is_resource($htmlBody)) {
            $htmlBody = stream_get_contents($htmlBody);
        }
        if (is_string($htmlBody) && $htmlBody !== '') {
            $payload['html'] = $htmlBody;
        }

        $textBody = $email->getTextBody();
        if (is_resource($textBody)) {
            $textBody = stream_get_contents($textBody);
        }
        if (is_string($textBody) && $textBody !== '') {
            $payload['text'] = $textBody;
        }

        if (! isset($payload['html']) && ! isset($payload['text'])) {
            $payload['text'] = ' ';
        }

        $attachments = [];
        foreach ($email->getAttachments() as $attachment) {
            $attachments[] = [
                'filename' => $attachment->getFilename() ?: 'attachment',
                'content' => base64_encode($attachment->getBody()),
            ];
        }
        if (! empty($attachments)) {
            $payload['attachments'] = $attachments;
        }

        $response = Http::withToken($this->apiKey)
            ->acceptJson()
            ->timeout(20)
            ->post($this->endpoint, $payload);

        if (! $response->successful()) {
            $errJson = $response->json();
            $errMsg = is_array($errJson) && ! empty($errJson['message'])
                ? (string) $errJson['message']
                : $response->body();

            throw new TransportException(
                sprintf('Resend API error (HTTP %d): %s', $response->status(), $errMsg),
                $response->status()
            );
        }
    }

    protected function formatAddress(Address $address): string
    {
        $name = trim($address->getName());
        if ($name !== '') {
            return sprintf('%s <%s>', $name, $address->getAddress());
        }

        return $address->getAddress();
    }

    public function __toString(): string
    {
        return 'resend';
    }
}

