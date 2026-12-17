<?php

namespace App\Jobs;

use App\Mail\GmailTransport;
use App\Models\User;
use App\Services\Access;
use App\Services\Settings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendNotice implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 180, 600];

    public function __construct(public int $notice) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('notice-'.$this->notice))->releaseAfter(30)->expireAfter(120)];
    }

    public function handle(): void
    {
        $n = DB::table('notices')->where('id', $this->notice)->whereNull('sent_at')->first();
        if (! $n || ! ($u = User::find($n->user_id)) || ! $u->active || ! $u->email) {
            return;
        }
        if (config('mail.default') === 'gmail' && GmailTransport::isReserved($u->email)) {
            return;
        }
        if (! Access::canDeliverNotice($u, $n)) {
            return;
        }
        // Customer reminders are personal inbox entries. Use the appointment's
        // branch for mail preferences without granting a desk inbox scope.
        $branchId = $n->branch_id;
        if ($n->appointment_id && ! $branchId) {
            $branchId = DB::table('appointments')->where('id', $n->appointment_id)
                ->where('revision', $n->appointment_revision)->where('status', 'confirmed')
                ->where('starts_at', '>', now())->value('branch_id');
            if (! $branchId) {
                return;
            }
        }
        $settings = Settings::get($branchId);
        $topic = match (true) {
            str_contains($n->url, '/orders') => 'email_orders',
            str_contains($n->url, '/book'), str_contains($n->url, '/appointments') => 'email_appointments',
            str_contains($n->url, '/tailoring') => 'email_workshop',
            default => 'email_notices',
        };
        if (! $settings['email_notices'] || ! $settings[$topic]) {
            return;
        }
        $shop = $settings['name'];
        Mail::send('mail.notice', ['shop' => $shop, 'brand' => $settings, 'n' => $n, 'customer' => $u->kind === 'customer'], function ($message) use ($u, $n, $settings, $shop) {
            $message->to($u->email, $u->name)->subject($shop.' — '.$n->title)
                ->from(config('mail.from.address'), $settings['sender_name'] ?: $shop);
            if ($settings['reply_to']) {
                $message->replyTo($settings['reply_to']);
            }
        });
        DB::table('notices')->where('id', $this->notice)->update(['sent_at' => now()]);
    }
}
