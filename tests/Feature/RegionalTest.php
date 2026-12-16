<?php

namespace Tests\Feature;

use App\Services\Money;
use App\Services\Phone;
use App\Services\Settings;
use App\Services\VisitCalendar;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RegionalTest extends TestCase
{
    use RefreshDatabase;

    private function rejects(string $field, callable $operation): void
    {
        try {
            $operation();
            $this->fail("Invalid $field was accepted");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_phone_presets_support_local_and_international_numbers(): void
    {
        foreach ([
            ['ET', '0911 123 456', '+251911123456'],
            ['GB', '07911 123456', '+447911123456'],
            ['AE', '050 123 4567', '+971501234567'],
        ] as [$country, $local, $full]) {
            $s = Settings::PRESETS[$country];
            foreach ([$local, $full, '00'.substr($full, 1)] as $phone) {
                Phone::check($phone, $s);
                $this->assertSame($full, Phone::key($phone, $s));
            }
            $this->rejects('phone', fn () => Phone::check('0123456', $s));
            $this->rejects('phone', fn () => Phone::check($full.' ext', $s));
            Phone::check('+14155550123', $s);
        }
    }

    public function test_registration_retains_unicode_and_display_phone_in_an_english_session(): void
    {
        $this->seed(IdentitySeeder::class);
        $data = ['name' => 'Zoë Álvarez', 'phone' => '0911 123 456', 'email' => 'regional@example.test'];
        $this->withSession(['locale' => 'de'])->post('/register', $data + [
            'password' => 'Example-Secret-732', 'password_confirmation' => 'Example-Secret-732',
        ])->assertRedirect('/account');
        $this->assertDatabaseHas('users', $data);
        $this->get('/account')->assertOk()->assertSee('lang="en"', false);
        $this->assertSame('en', app()->getLocale());
    }

    public function test_normalized_phone_search_keeps_existing_access_scope(): void
    {
        $this->seed(IdentitySeeder::class);
        $owner = DB::table('users')->where('kind', 'owner')->first();
        DB::table('users')->where('id', $owner->id)->update(['phone' => '0911 123 456']);
        foreach (['+251 911 123456', '00251911123456', '0911-123456'] as $input) {
            $query = DB::table('users')->where(function ($q) use ($input) {
                $q->where('name', 'missing');
                Phone::orWhereMatches($q, $input, Settings::PRESETS['ET']);
            });
            $this->assertTrue((clone $query)->where('id', $owner->id)->exists());
            $this->assertFalse((clone $query)->where('id', '<>', $owner->id)->exists());
        }
    }

    public function test_ambiguous_and_nonexistent_times_are_hidden_and_rejected(): void
    {
        $zone = 'Europe/London';
        foreach (['2026-03-29 01:30', '2026-10-25 01:30'] as $wall) {
            $this->assertNull(VisitCalendar::wall($wall, $zone, false));
            $this->rejects('visit', fn () => VisitCalendar::wall($wall, $zone));
        }
        $this->assertSame('2026-03-29 01:30', VisitCalendar::wall('2026-03-29 02:30', $zone)->utc()->format('Y-m-d H:i'));
        $this->assertSame('2026-10-25 02:30', VisitCalendar::wall('2026-10-25 02:30', $zone)->utc()->format('Y-m-d H:i'));
    }

    public function test_receipt_money_is_exact_for_zero_two_and_three_places(): void
    {
        $kwd = ['currency' => 'KWD', 'precision' => Settings::precision('KWD'), 'group' => 'space', 'decimal' => ',', 'placement' => 'after'];
        $jpy = ['currency' => 'JPY', 'precision' => Settings::precision('JPY'), 'symbol' => '¥', 'placement' => 'before'];
        $gbp = Settings::PRESETS['GB'] + ['precision' => Settings::precision('GBP')];
        $this->assertSame(1234567, Money::parse('1234.567', $kwd));
        $this->assertSame('1 234,567 KWD', Money::format(1234567, $kwd));
        $this->assertSame('-0.001', Money::major(-1, $kwd));
        $this->assertSame('£1,234.50', Money::format(Money::parse('1234.5', $gbp), $gbp));
        $this->assertSame('¥1,235', Money::format(Money::parse('1235', $jpy), $jpy));
        $this->assertSame(1, Money::portion(5, 1000));
        $this->rejects('amount', fn () => Money::parse('1234.0001', $kwd));
        $this->rejects('amount', fn () => Money::parse('1234.5', $jpy));
    }
}
