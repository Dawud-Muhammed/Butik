<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class TestMailController
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()?->kind === 'owner' && config('mail.default') === 'gmail', 403);

        // Never accept a recipient or message from the browser.
        $name = config('app.name');
        $body = "This is a test email from {$name}.\n\nSent from ".config('app.url')." using the site's email settings. No action is needed.";
        try {
            $sent = Mail::raw($body, fn (Message $mail) => $mail
                ->to(config('mail.from.address'))->subject($name.' demo email test'));
        } catch (TransportExceptionInterface) {
            return response()->json(['sent' => false], 502);
        }

        return response()->json([
            'sent' => $sent !== null,
            'inboxConfirmed' => $sent && str_contains($sent->getDebug(), 'Gmail applied the INBOX label.'),
        ], $sent ? 200 : 502);
    }
}
