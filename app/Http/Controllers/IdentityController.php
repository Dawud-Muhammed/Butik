<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\AccountMessage;
use App\Services\Access;
use App\Services\Desk;
use App\Services\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class IdentityController extends Controller
{
    public function form(Request $request)
    {
        $mode = $request->route()->getName();
        if ($mode === 'otp' && ! $request->session()->has('pending')) {
            return redirect('/login');
        }
        if ($mode === 'login' && $request->has('next')) {
            $target = (string) $request->query('next');
            if (preg_match('~^/(book|checkout|orders|account|tailoring|bag|wishlist)(?:[/?][^\r\n\\\\]*)?$~D', $target)) {
                $request->session()->put('url.intended', url($target));
            }
        }

        return Inertia::render('Identity', [
            'mode' => $mode, 'email' => (string) $request->query('email', ''),
            'token' => $request->route('token'), 'staffOtp' => (bool) $request->session()->get('pending.staff'),
        ]);
    }

    private function finish(Request $request, User $user)
    {
        if ($user->kind !== 'customer' && ! Access::branches($user)) {
            throw ValidationException::withMessages(['email' => 'Please ask the owner for an active branch assignment.']);
        }
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget(['pending', 'branch_id']);
        $request->session()->put('epoch', (int) $user->session_epoch);
        if ($user->kind !== 'customer') {
            $request->session()->forget('url.intended');

            return redirect('/desk');
        }

        $request->session()->put('appearance.transfer', true);
        $saved = DB::table('products')->whereIn('id', $request->session()->pull('wishlist', []))->pluck('id');
        DB::table('saved_products')->insertOrIgnore($saved->map(fn ($id) => ['product_id' => $id, 'user_id' => $user->id])->all());

        return redirect()->intended('/account');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:256']);
        $email = strtolower($data['email']);
        $key = 'login:'.hash('sha256', $email.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw ValidationException::withMessages(['email' => 'Too many sign-in attempts. Please wait a few minutes.']);
        }
        $user = User::where('email', $email)->where('active', true)->first();
        $staff = $request->is('staff/login');
        if (! $user || ! Hash::check($data['password'], $user->password) || $staff !== ($user->kind !== 'customer')) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['email' => 'Check your credentials and that you are on the correct sign-in page.']);
        }
        RateLimiter::clear($key);
        if (! Access::needsOtp($user)) {
            return $this->finish($request, $user);
        }
        $code = (string) random_int(100000, 999999);
        $request->session()->regenerate();
        $request->session()->put('pending', [
            'id' => $user->id, 'digest' => Hash::make($code), 'ends' => now()->addMinutes(5)->timestamp,
            'tries' => 0, 'staff' => $staff, 'epoch' => $user->session_epoch,
        ]);
        try {
            $user->notify(new AccountMessage('Your sign-in code', "Your personal sign-in code is $code. It expires in five minutes."));
        } catch (\Throwable $e) {
            $request->session()->forget('pending');
            throw ValidationException::withMessages(['email' => 'Email delivery failed. Contact the shop to check its mail service.']);
        }

        return redirect('/two-factor');
    }

    public function otp(Request $request)
    {
        $pending = $request->session()->get('pending');
        if (! $pending || $pending['ends'] <= now()->timestamp || $pending['tries'] >= 5) {
            $request->session()->forget('pending');

            return redirect(($pending['staff'] ?? false) ? '/staff/login' : '/login')->withErrors(['email' => 'Please sign in again to receive a new code.']);
        }
        $request->session()->increment('pending.tries');
        $code = $request->validate(['code' => 'required|digits:6'])['code'];
        if (! Hash::check($code, $pending['digest'])) {
            throw ValidationException::withMessages(['code' => 'The code is incorrect.']);
        }
        $user = User::where('active', true)->where('session_epoch', $pending['epoch'])->findOrFail($pending['id']);

        return $this->finish($request, $user);
    }

    public function register(Request $request)
    {
        $request->merge(['email' => strtolower((string) $request->email)]);
        $data = $request->validate([
            'name' => 'required|string|max:120', 'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'required|string|max:32|min:7', 'password' => 'required|string|min:10|max:72|confirmed',
            'kind' => 'prohibited', 'role' => 'prohibited', 'branch_id' => 'prohibited', 'permissions' => 'prohibited',
        ]);
        Phone::check($request->phone);
        $user = DB::transaction(function () use ($data) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$data['email']]);
            $reserved = DB::table('staff_invitations')->where('email', $data['email'])->whereNull('accepted_at')
                ->whereNull('cancelled_at')->where('expires_at', '>', now())->exists();
            if ($reserved || User::where('email', $data['email'])->exists()) {
                throw ValidationException::withMessages(['email' => 'This email is in use. Sign in or check your email for an invitation.']);
            }

            return User::create($data);
        });

        return $this->finish($request, $user->refresh());
    }

    public function forgot(Request $request)
    {
        $email = strtolower($request->validate(['email' => 'required|email|max:255'])['email']);
        Password::sendResetLink(['email' => $email, 'active' => true]);

        return back()->with('success', 'If this account is active, check your inbox for a reset link.');
    }

    public function reset(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string|confirmed|min:10|max:72', 'token' => 'required|string']);
        $staff = false;
        $status = DB::transaction(function () use ($data, &$staff) {
            // Serialize token verification and consumption with suspension and other resets.
            User::where('email', $data['email'])->lockForUpdate()->first();

            return Password::reset($data + ['active' => true], function (User $user, string $password) use (&$staff) {
                $user->forceFill(['password' => $password])->save();
                Access::invalidate($user->id);
                Desk::audit('password.reset', 'user', $user->id);
                $staff = $user->kind !== 'customer';
            });
        });
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => 'This link is invalid or expired. Request another one.']);
        }

        return redirect($staff ? '/staff/login' : '/login')->with('success', 'Your password has been reset.');
    }

    public function profile(Request $request)
    {
        $user = $request->user();
        $canUseEmailOtp = Access::canUseEmailOtp($user);
        if ($request->isMethod('GET')) {
            return Inertia::render('Profile', [
                'canUseEmailOtp' => $canUseEmailOtp,
                'emailOtp' => $canUseEmailOtp && $user->email_otp,
            ]);
        }
        $data = $request->validate([
            'name' => 'required|string|max:120', 'phone' => 'required|string|max:32|min:7',
            'email_otp' => 'required|boolean', 'current_password' => 'required|current_password',
            'password' => 'nullable|string|confirmed|min:10|max:72',
        ]);
        if (! $canUseEmailOtp && $data['email_otp']) {
            throw ValidationException::withMessages(['email_otp' => 'This demo account cannot receive email codes.']);
        }
        $logout = (bool) ($data['password'] ?? null) || $user->email_otp !== $data['email_otp'];
        Phone::check($request->phone);
        DB::transaction(function () use ($data, $user, $logout) {
            $user->fill(['name' => $data['name'], 'phone' => $data['phone']]);
            $user->email_otp = $data['email_otp'];
            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }
            $user->save();
            if ($logout) {
                Access::invalidate($user->id);
            }
            Desk::audit('profile.updated', 'user', $user->id, ['security_changed' => $logout]);
        });
        if ($logout) {
            return $this->logout($request)->with('success', 'Security updated. Sign in again.');
        }

        return back()->with('success', 'Profile saved.');
    }

    public function logout(Request $request)
    {
        $staff = $request->user()->kind !== 'customer';
        Auth::logout();
        $request->session()->invalidate();
        Inertia::clearHistory();
        $request->session()->regenerateToken();

        return redirect($staff ? '/staff/login' : '/');
    }
}
