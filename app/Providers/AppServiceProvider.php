<?php

namespace App\Providers;

use App\Services\Settings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        ResetPassword::toMailUsing(function ($user, string $token) {
            $shop = Settings::get();
            $link = rtrim(config('app.url'), '/').route('password.reset', ['token' => $token, 'email' => $user->email], false);

            $message = (new MailMessage)->subject('Reset your password · '.$shop['name'])
                ->from(config('mail.from.address'), $shop['sender_name'] ?: $shop['name']);
            if ($shop['reply_to']) {
                $message->replyTo($shop['reply_to']);
            }

            return $message->view('mail.account', ['shop' => $shop, 'title' => 'Reset your password', 'text' => 'Use this private link to choose a new password.',
                'action' => 'Reset password', 'link' => $link]);
        });

        // Never copy OTPs, links or customer correspondence to the Laravel log.
        if (config('mail.default') === 'log') {
            if (! $this->app->environment(['local', 'testing'])) {
                throw new \LogicException('Configure a delivery transport before sending account mail.');
            }
            config(['mail.default' => 'array']);
        }
        if ($this->app->environment('local') && config('mail.default') === 'array') {
            Event::listen(MessageSending::class, function (MessageSending $event) {
                foreach ($event->message->getTo() as $recipient) {
                    $key = 'preview.'.hash('sha256', strtolower($recipient->getAddress()));
                    $body = $event->message->getHtmlBody() ?: $event->message->getTextBody();
                    Cache::put($key, Crypt::encryptString((string) $body), now()->addMinutes(10));
                }
            });
        }
    }
}
