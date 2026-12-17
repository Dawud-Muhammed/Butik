<?php

namespace App\Mail;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\RawMessage;

final class GmailTransport extends AbstractTransport
{
    public function __construct(#[\SensitiveParameter] private readonly array $config)
    {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'gmail+oauth://default';
    }

    public static function isReserved(string $email): bool
    {
        return (bool) preg_match('/(?:@|\.)(?:test|localhost|example|invalid|example\.(?:org|net|com))\.?$/iD', $email);
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $envelope ??= Envelope::create($message);
        foreach ($envelope->getRecipients() as $recipient) {
            if (self::isReserved($recipient->getAddress())) {
                return null;
            }
        }

        return parent::send($message, $envelope);
    }

    protected function doSend(SentMessage $message): void
    {
        try {
            $auth = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(12)
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'refresh_token',
                    'client_id' => $this->config['client_id'],
                    'client_secret' => $this->config['client_secret'],
                    'refresh_token' => $this->config['refresh_token'],
                ]);
            $token = $auth->json('access_token');
            if (! $auth->successful() || ! is_string($token) || $token === '') {
                throw new TransportException('Gmail authorization failed (HTTP '.$auth->status().').');
            }

            // Gmail expects the entire MIME message as unpadded base64url.
            // Retrying a timed-out submission could deliver a duplicate.
            $raw = rtrim(strtr(base64_encode($message->toString()), '+/', '-_'), '=');
            $sent = Http::withToken($token)->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(15)
                ->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', ['raw' => $raw]);
            $id = $sent->json('id');
            if (! $sent->successful() || ! is_string($id) || $id === '') {
                throw new TransportException('Gmail did not confirm sending (HTTP '.$sent->status().').');
            }
            $message->setMessageId($id);
            if (in_array('INBOX', (array) $sent->json('labelIds'), true)) {
                $message->appendDebug('Gmail applied the INBOX label.');
            }
        } catch (ConnectionException) {
            throw new TransportException('Could not connect to Gmail.');
        }
    }
}
