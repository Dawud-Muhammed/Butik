<?php

namespace Tests\Feature;

use App\Http\Controllers\TestMailController;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Mailer\Exception\TransportException;

class GmailTransportTest extends TestCase
{
    private const TOKEN = 'https://oauth2.googleapis.com/token';

    private const SEND = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'mail.default' => 'gmail',
            'mail.mailers.gmail.client_id' => 'client',
            'mail.mailers.gmail.client_secret' => 'secret',
            'mail.mailers.gmail.refresh_token' => 'refresh',
            'mail.from.address' => 'sender@shop.demo',
            'mail.from.name' => 'Demo',
        ]);
    }

    public function test_owner_can_send_only_to_the_configured_address(): void
    {
        Http::fake([
            self::TOKEN => Http::response(['access_token' => 'access']),
            self::SEND => Http::response(['id' => 'confirmed', 'labelIds' => ['SENT', 'INBOX']]),
        ]);
        $request = Request::create('/', 'POST', ['to' => 'other@shop.demo', 'message' => 'untrusted']);
        $request->setUserResolver(fn () => (object) ['kind' => 'owner']);
        $response = (new TestMailController)($request);
        $this->assertTrue($response->getData()->sent);
        $this->assertTrue($response->getData()->inboxConfirmed);

        Http::assertSentCount(2);
        [$auth, $mail] = Http::recorded()->pluck(0);
        $this->assertSame('refresh_token', $auth['grant_type']);
        $this->assertSame('refresh', $auth['refresh_token']);
        $this->assertTrue($mail->hasHeader('Authorization', 'Bearer access'));
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9_-]+$/', $mail['raw']);
        $mime = base64_decode(strtr($mail['raw'], '-_', '+/'), true);
        $this->assertStringContainsString('To: sender@shop.demo', $mime);
        $this->assertStringContainsString('demo email test', $mime);
        $this->assertStringNotContainsString('other@shop.demo', $mime);
        $this->assertStringNotContainsString('untrusted', $mime);
    }

    public function test_staff_cannot_send_owner_tests(): void
    {
        $request = Request::create('/', 'POST');
        $request->setUserResolver(fn () => (object) ['kind' => 'staff']);
        $this->expectException(HttpException::class);
        (new TestMailController)($request);
    }

    public function test_fictional_addresses_do_not_contact_google(): void
    {
        Http::fake();
        foreach (['owner@demo.test', 'sample@EXAMPLE.com', 'visitor@demo.invalid'] as $address) {
            $this->assertNull(Mail::raw('sample', fn ($mail) => $mail->to($address)));
        }
        Http::assertNothingSent();
    }

    public function test_failed_refresh_does_not_try_delivery_or_expose_response(): void
    {
        Http::fake([self::TOKEN => Http::response(['error' => 'sensitive'], 400)]);
        try {
            Mail::raw('sample', fn ($mail) => $mail->to('staff@shop.demo'));
            $this->fail('The token was rejected.');
        } catch (TransportException $e) {
            $this->assertStringNotContainsString('sensitive', $e->getMessage());
            Http::assertSentCount(1);
        }
    }

    public function test_unconfirmed_delivery_is_not_retried_or_reported_as_success(): void
    {
        Http::fake([
            self::TOKEN => Http::response(['access_token' => 'access']),
            self::SEND => Http::response([]),
        ]);
        $request = Request::create('/', 'POST');
        $request->setUserResolver(fn () => (object) ['kind' => 'owner']);
        $response = (new TestMailController)($request);
        $this->assertSame(502, $response->status());
        $this->assertFalse($response->getData()->sent);
        Http::assertSentCount(2);
    }
}
