<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\Desk;
use App\Services\SettingFields;
use App\Services\Settings;
use App\Services\SettingsHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

/** Only the administrator created by the private console bootstrap can complete this installation. */
class SetupController extends Controller
{
    private const STEPS = [
        1 => ['Security'], 2 => ['Identity'], 3 => ['Region'], 4 => [],
        5 => ['Finance', 'Sales'], 6 => ['Appointments', 'Tailoring'],
        7 => ['Appearance', 'Products', 'Communication'], 8 => ['Discovery'], 9 => [],
    ];

    private function state(Request $r, bool $lock = false): object
    {
        $state = DB::table('installations')->whereNull('activated_at')->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($state, 404);
        abort_unless($r->user()->kind === 'owner' && $state->owner_id === $r->user()->id, 403);
        $state->draft = $state->draft ? decrypt($state->draft) : [
            'values' => Settings::defaults(),
            'branch' => [
                'branch_name' => '', 'branch_code' => 'MAIN', 'branch_address' => '', 'branch_phone' => '',
                'opens_at' => '09:00', 'closes_at' => '18:00', 'closed_days' => [7],
                'allow_pickup' => true, 'allow_delivery' => false, 'delivery_fee' => 0,
            ],
            'account' => ['method' => 'cash', 'provider' => '', 'holder' => '', 'account' => '', 'instructions' => ''],
        ];

        return $state;
    }

    public function show(Request $r)
    {
        $state = $this->state($r);
        $step = min($state->step, max($state->step > 1 ? 2 : 1, $r->integer('step', $state->step)));

        return Inertia::render('Setup', SettingFields::editor() + [
            'step' => $step, 'maximum' => $state->step, 'revision' => $state->revision, 'initial' => $state->draft,
            'steps' => self::STEPS, 'localMail' => in_array(config('mail.default'), ['array', 'log']),
        ]);
    }

    public function advance(Request $r)
    {
        $step = $r->validate(['step' => 'required|integer|between:1,9', 'revision' => 'required|integer|min:1'])['step'];
        $next = DB::transaction(function () use ($r, $step) {
            $state = $this->state($r, true);
            if ($state->revision !== $r->integer('revision') || $state->step < $step || ($step == 1 && $state->step > 1)) {
                SettingFields::fail('revision', 'Setup changed in another window. Reload to continue from your last saved step.');
            }
            if ($step == 9) {
                $r->validate(['ready' => 'accepted']);
                $this->activate($state);

                return null;
            }
            $draft = $state->draft;
            $maximum = max($state->step, $step + 1);
            $fields = [];
            foreach (self::STEPS[$step] as $section) {
                $fields = array_merge($fields, array_keys(SettingFields::SECTIONS[$section]));
            }
            if ($step == 4) {
                $fields[] = 'holidays';
            }
            $draft['values'] = SettingFields::read($r, $draft['values'], $fields);
            switch ($step) {
                case 1:
                    $r->validate(['current_password' => 'required|current_password', 'password' => 'required|string|min:12|max:72|confirmed']);
                    if (Hash::check($r->password, $r->user()->password)) {
                        SettingFields::fail('password', 'Choose a password different from the bootstrap password.');
                    }
                    $r->user()->forceFill(['password' => $r->password])->save();
                    Access::invalidate($r->user()->id);
                    $r->session()->regenerate();
                    $r->session()->put('epoch', $r->user()->refresh()->session_epoch);
                    break;
                case 2:
                    $r->validate(['name' => 'required|string|max:40', 'email' => 'required|email|max:180', 'phone' => 'required|string|min:7|max:32']);
                    break;
                case 3:
                    $r->validate(['country' => 'required', 'currency' => 'required', 'timezone' => 'required']);
                    if ($state->step > 4 && $state->draft['values']['currency'] !== $draft['values']['currency']) {
                        // Reconfirm charges and payment destinations in the new currency, even before activation.
                        $draft['branch']['delivery_fee'] = 0;
                        $draft['values']['free_delivery'] = 0;
                        $draft['account'] = ['method' => 'cash', 'provider' => '', 'holder' => '', 'account' => '', 'instructions' => ''];
                        $maximum = 4;
                    }
                    break;
                case 4:
                    $draft['branch'] = $r->validate([
                        'branch_name' => 'required|string|max:100', 'branch_code' => 'required|alpha_dash:ascii|max:32',
                        'branch_address' => 'required|string|max:250', 'branch_phone' => 'required|string|min:7|max:32',
                        'opens_at' => 'required|date_format:H:i', 'closes_at' => 'required|date_format:H:i|after:opens_at',
                        'closed_days' => 'sometimes|array|max:6', 'closed_days.*' => 'integer|distinct|min:1|max:7',
                        'allow_pickup' => 'required|boolean', 'allow_delivery' => 'required|boolean',
                        'delivery_fee' => 'required|integer|between:0,1000000000',
                    ]) + ['closed_days' => []];
                    if (! $r->boolean('allow_pickup') && ! $r->boolean('allow_delivery')) {
                        SettingFields::fail('allow_pickup', 'Offer pickup, delivery or both.');
                    }
                    break;
                case 5:
                    $draft['account'] = $r->validate([
                        'method' => 'required|in:cash,bank,wallet', 'provider' => 'required_unless:method,cash|nullable|string|max:90',
                        'account' => 'required_unless:method,cash|nullable|string|max:90', 'holder' => 'required_unless:method,cash|nullable|string|max:100',
                        'instructions' => 'nullable|string|max:700',
                    ]);
                    if ($r->input('method') === 'cash' && ! $draft['values']['cash_enabled']) {
                        SettingFields::fail('method', 'Enable counter cash or add a payment destination.');
                    }
                    break;
            }
            DB::table('installations')->where('id', 1)->update([
                'step' => $maximum, 'revision' => $state->revision + 1, 'draft' => encrypt($draft), 'updated_at' => now(),
            ]);
            Desk::audit('setup.saved', 'installation', 1, ['step' => $step]);

            return $maximum;
        });

        return $next ? redirect('/desk/setup') : redirect('/desk/settings')->with('success', 'Your storefront is active. Review your settings and add your first products.');
    }

    private function activate(object $state): void
    {
        $branch = $state->draft['branch'];
        DB::table('branches')->where('id', $state->first_branch_id)->update([
            'name' => $branch['branch_name'], 'code' => strtoupper($branch['branch_code']),
            'address' => $branch['branch_address'], 'phone' => $branch['branch_phone'],
            'opens_at' => $branch['opens_at'], 'closes_at' => $branch['closes_at'],
            'closed_days' => json_encode(array_map('intval', $branch['closed_days'])),
            'pickup' => $branch['allow_pickup'], 'delivery' => $branch['allow_delivery'],
            'delivery_fee' => $branch['delivery_fee'], 'updated_at' => now(),
        ]);
        $account = $state->draft['account'];
        if ($account['method'] !== 'cash') {
            $account['account'] = strtoupper(preg_replace('/\s+/', '', $account['account']));
            $currency = $state->draft['values']['currency'];
            DB::table('payment_accounts')->insert($account + [
                'currency' => $currency, 'precision' => Settings::precision($currency),
                'branch_id' => $state->first_branch_id, 'created_at' => now(), 'updated_at' => now(), 'requires_proof' => true,
            ]);
        }
        SettingFields::check($state->draft['values']);
        $values = SettingFields::publishMedia($state->draft['values']);
        $version = DB::table('brand_versions')->insertGetId([
            'user_id' => $state->owner_id, 'publisher_id' => $state->owner_id, 'reason' => 'First activation',
            'data' => json_encode($values, JSON_THROW_ON_ERROR),
            'changes' => json_encode(SettingsHistory::changes(Settings::defaults(), $values), JSON_THROW_ON_ERROR),
            'created_at' => now(), 'published_at' => now(),
        ]);
        DB::table('installations')->where('id', 1)->update([
            'draft' => null, 'activated_at' => now(), 'updated_at' => now(), 'revision' => $state->revision + 1,
        ]);
        Settings::forget();
        Desk::audit('setup.activated', 'brand', $version);
    }
}
