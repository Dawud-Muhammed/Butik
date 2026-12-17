<?php

namespace App\Http\Controllers;

use App\Mail\GmailTransport;
use App\Models\User;
use App\Notifications\AccountMessage;
use App\Services\Access;
use App\Services\Desk;
use App\Services\VisitCalendar;
use App\Services\Workshop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TeamController extends Controller
{
    private function fail(string $text): never
    {
        throw ValidationException::withMessages(['team' => $text]);
    }

    // A delegate must hold every permission in each granted role at this specific location.
    private function fingerprint(User $actor, array $grants, string $required): string
    {
        if (! $actor->active || ! in_array($actor->kind, ['owner', 'staff'])) {
            abort(403);
        }
        $branches = array_keys($grants);
        foreach ($grants as $branch => $ids) {
            abort_unless(ctype_digit((string) $branch) && is_array($ids) && count($ids) > 0, 422);
        }
        if (DB::table('branches')->whereIn('id', $branches)->where('active', true)
            ->orderBy('id')->sharedLock()->pluck('id')->count() !== count($branches)) {
            $this->fail('An assigned branch is no longer available.');
        }
        // Lock roles in deterministic order and validate every branch independently.
        $requested = collect($grants)->flatten()->unique()->values();
        $roles = DB::table('roles')->whereIn('id', $requested)->where('protected', false)
            ->where('archived', false)->orderBy('id')->lockForUpdate()->pluck('id');
        if ($requested->count() !== $roles->count()) {
            $this->fail('Select an active staff role.');
        }
        $permissions = Access::permissionsByBranch($actor, $branches);
        $keysByRole = DB::table('role_permissions')->whereIn('role_id', $roles)->orderBy('permission')
            ->get(['role_id', 'permission'])->groupBy('role_id');
        $hashes = [];
        foreach ($grants as $id => $ids) {
            $can = $permissions[$id] ?? [];
            abort_unless(in_array($required, $can, true), 403);
            foreach (array_unique($ids) as $rid) {
                $keys = $keysByRole->get($rid, collect())->pluck('permission')->all();
                abort_if(! $keys || array_diff($keys, $can), 403);
                $hashes[] = $id.'-'.$rid.':'.implode(',', $keys);
            }
        }
        sort($hashes);

        return hash('sha256', json_encode($hashes));
    }

    private function attach(int $id, array $grants): void
    {
        $assignments = [];
        foreach ($grants as $branch => $roles) {
            foreach (array_unique($roles) as $role) {
                $assignments[] = ['user_id' => $id, 'branch_id' => $branch, 'role_id' => $role, 'active' => true];
            }
        }
        DB::table('branch_user_roles')->upsert($assignments, ['branch_id', 'user_id', 'role_id'], ['active']);
    }

    public function index(Request $request)
    {
        Desk::check('staff.view');
        $wide = $request->user()->kind === 'owner';
        $branch = Desk::branch();
        $teamBranches = $wide ? Access::branches($request->user()) : DB::table('branches')->where('id', $branch)->get()->all();
        $roles = DB::table('roles')->where('archived', false)->where('protected', false)->orderBy('name')->get(['id', 'name', 'description']);
        $perms = DB::table('role_permissions')->get()->groupBy('role_id');
        $allowed = Access::permissions($request->user(), $branch);
        $roles = $roles->map(function ($role) use ($perms, $allowed) {
            $role->keys = collect($perms->get($role->id, []))->pluck('permission')->sort()->values()->all();
            $role->assignable = ! array_diff($role->keys, $allowed);

            return $role;
        });
        $links = DB::table('branch_user_roles')->when(! $wide, fn ($q) => $q->where('branch_id', $branch))->where('active', true)->get();
        $staff = User::where('kind', 'staff')->when(! $wide, fn ($q) => $q->whereIn('id', $links->pluck('user_id')))->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'active'])->map(function ($u) use ($links, $roles) {
                $assigned = $links->where('user_id', $u->id);
                $u->grants = $assigned->groupBy('branch_id')->map(fn ($set) => $set->pluck('role_id')->all());
                $u->editable = ! array_diff($assigned->pluck('role_id')->all(), $roles->where('assignable', true)->pluck('id')->all());

                return $u;
            });
        $invites = DB::table('staff_invitations')->whereNull('accepted_at')->whereNull('cancelled_at')
            ->when(! $wide, fn ($q) => $q->where('branch_id', $branch)->where('issuer_id', $request->user()->id))
            ->orderByDesc('created_at')->get(['id', 'name', 'email', 'expires_at']);

        $jobs = $measurers = $visits = [];
        if (Desk::can('jobs.assign')) {
            $jobs = DB::table('jobs')->where('branch_id', $branch)->whereNotIn('status', ['ready', 'completed', 'cancelled'])
                ->orderBy('due_date')->get(['id', 'number', 'measurer_id', 'staff_id', 'inspector_id', 'revision']);
            $measurers = VisitCalendar::team($branch, 'measurement');
        }
        if (Desk::can('appointments.view') && Desk::can('appointments.reschedule')) {
            $visits = DB::table('appointments')->where('branch_id', $branch)->whereIn('status', ['confirmed', 'requested'])
                ->when(! Desk::can('fittings.schedule') || ! Desk::can('jobs.schedule'), fn ($q) => $q->whereNull('job_id'))
                ->orderBy('starts_at')->get(['id', 'staff_id', 'starts_at']);
        }

        return Inertia::render('Team', compact('teamBranches', 'roles', 'staff', 'invites', 'wide', 'jobs', 'measurers', 'visits'));
    }

    public function reassign(Request $request, int $id)
    {
        Desk::check('staff.view');
        Desk::check('jobs.assign');
        $input = $request->validate([
            'revision' => 'required|integer', 'measurer_id' => 'required|integer', 'reason' => 'required|string|max:400',
        ]);
        DB::transaction(function () use ($id, $input) {
            VisitCalendar::lock();
            $branch = Desk::branch();
            $job = DB::table('jobs')->where('branch_id', $branch)->lockForUpdate()->find($id);
            abort_unless($job, 404);
            if ((int) $input['revision'] !== $job->revision || in_array($job->status, ['ready', 'completed', 'cancelled'], true)) {
                $this->fail('This ticket changed. Refresh and review the assignment.');
            }
            $next = (int) $input['measurer_id'];
            if ($job->measurer_id === $next) {
                $this->fail('Choose a different measurer.');
            }
            DB::table('users')->where('id', $next)->sharedLock()->first();
            Workshop::activeStaff($branch, $next, 'measurements.record');
            DB::table('jobs')->where('id', $id)->update([
                'measurer_id' => $next, 'revision' => $job->revision + 1, 'updated_at' => now(),
            ]);
            Workshop::event($job, 'Measurer reassigned', $input['reason']);
            Desk::audit('staff.reassigned', 'job', $id, [
                'previous' => $job->measurer_id, 'staff_id' => $next, 'reason' => $input['reason'],
            ], $branch);
            Desk::notify($next, $job->number, 'A measurement ticket has been assigned to you.',
                '/desk/tailoring/'.$id, $branch, 'measurements.record');
        }, 3);

        return back()->with('success', 'Measurer changed. Existing readings and booked visits are unchanged.');
    }

    private function requireInvitationInbox(string $email): void
    {
        if (app()->environment('demo') && GmailTransport::isReserved($email)) {
            throw ValidationException::withMessages(['email' => 'Use a real email address for staff invitations.']);
        }
    }

    private function deliver(string $email, string $name, string $token)
    {
        try {
            $shop = Desk::brand()['name'];
            Notification::route('mail', $email)->notify(new AccountMessage("Join $shop",
                "Hello $name, you have been invited to the staff workspace at $shop. Set your password using this one-time link within 24 hours.",
                rtrim(config('app.url'), '/').'/invite/'.$token));
        } catch (\Throwable $e) {
            return back()->withErrors(['delivery' => 'Invitation saved, but mail delivery failed. Check the mail service and resend it.']);
        }

        return back()->with('success', 'Invitation sent. The email link is valid for 24 hours.');
    }

    public function invite(Request $request)
    {
        Desk::check('staff.invite');
        $request->merge(['email' => strtolower((string) $request->email)]);
        $data = $request->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'required|string|min:7|max:32', 'grants' => 'required|array|min:1', 'grants.*' => 'required|array|min:1',
            'grants.*.*' => 'integer|min:1']);
        $this->requireInvitationInbox($data['email']);
        $user = $request->user();
        if ($user->kind !== 'owner') {
            abort_unless(array_keys($data['grants']) === [Desk::branch()], 403);
        }
        $token = Str::random(64);
        DB::transaction(function () use ($data, $user, $token) {
            $issuer = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($issuer->active && $issuer->session_epoch === $user->session_epoch, 403);
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$data['email']]);
            if (User::where('email', $data['email'])->exists()) {
                $this->fail('This email is already registered.');
            }
            $pending = DB::table('staff_invitations')->where('email', $data['email'])->whereNull('cancelled_at')->whereNull('accepted_at');
            if ((clone $pending)->where('expires_at', '>', now())->exists()) {
                $this->fail('A pending invitation already exists for this email.');
            }
            $pending->update(['cancelled_at' => now()]);
            $fingerprint = $this->fingerprint($user, $data['grants'], 'staff.invite');
            $id = DB::table('staff_invitations')->insertGetId([
                'name' => $data['name'], 'phone' => $data['phone'], 'email' => $data['email'], 'issuer_id' => $user->id,
                'branch_id' => array_key_first($data['grants']), 'digest' => hash('sha256', $token), 'fingerprint' => $fingerprint,
                'grants' => json_encode($data['grants']), 'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->addDay(),
            ]);
            Desk::audit('staff.invited', 'invitation', $id, ['grants' => $data['grants']]);
        });

        return $this->deliver($data['email'], $data['name'], $token);
    }

    public function reviseInvitation(Request $request, int $id, string $action)
    {
        Desk::check('staff.invite');
        $token = Str::random(64);
        $actor = $request->user();
        $invite = DB::transaction(function () use ($id, $action, $token, $actor) {
            $row = DB::table('staff_invitations')->whereNull('accepted_at')->whereNull('cancelled_at')->lockForUpdate()->find($id);
            abort_unless($row, 404);
            if ($actor->kind !== 'owner') {
                abort_unless($row->issuer_id === $actor->id && $row->branch_id === Desk::branch(), 403);
            }
            $changes = ['updated_at' => now()];
            if ($action === 'cancel') {
                $changes['cancelled_at'] = now();
            } else {
                $this->requireInvitationInbox($row->email);
                if (User::where('email', $row->email)->exists()) {
                    $this->fail('This email is already registered. Cancel this invitation.');
                }
                $fingerprint = $this->fingerprint($actor, json_decode($row->grants, true), 'staff.invite');
                if (! hash_equals($row->fingerprint, $fingerprint)) {
                    $this->fail('Permissions changed. Cancel and create a new invitation.');
                }
                $changes += ['digest' => hash('sha256', $token), 'expires_at' => now()->addDay(), 'issuer_id' => $actor->id];
            }
            DB::table('staff_invitations')->where('id', $id)->update($changes);
            Desk::audit('invitation.'.$action, 'invitation', $id);

            return $row;
        });
        if ($action === 'cancel') {
            return back()->with('success', 'Invitation cancelled.');
        }

        return $this->deliver($invite->email, $invite->name, $token);
    }

    private function pending(string $token, bool $lock = false)
    {
        return DB::table('staff_invitations')->where('digest', hash('sha256', $token))->whereNull('accepted_at')
            ->whereNull('cancelled_at')->where('expires_at', '>', now())->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    public function showInvite(string $token)
    {
        $row = $this->pending($token);

        return Inertia::render('Identity', ['mode' => $row ? 'invite' : 'invalid', 'email' => $row?->email, 'token' => $token]);
    }

    public function activate(Request $request, string $token)
    {
        $pass = $request->validate(['password' => 'required|string|min:10|max:72|confirmed'])['password'];
        DB::transaction(function () use ($token, $pass) {
            $invite = $this->pending($token, true);
            if (! $invite || User::where('email', $invite->email)->exists()) {
                $this->fail('This invitation is no longer usable. Contact the shop.');
            }
            $issuer = User::lockForUpdate()->findOrFail($invite->issuer_id);
            $grants = json_decode($invite->grants, true);
            if (! hash_equals($invite->fingerprint, $this->fingerprint($issuer, $grants, 'staff.invite'))) {
                $this->fail('Your permissions changed. Ask for a new invitation.');
            }
            $staff = User::forceCreate(['email' => $invite->email, 'name' => $invite->name, 'phone' => $invite->phone,
                'kind' => 'staff', 'email_verified_at' => now(), 'password' => $pass]);
            $this->attach($staff->id, $grants);
            DB::table('staff_invitations')->where('id', $invite->id)->update(['accepted_at' => now()]);
            Desk::audit('invitation.accepted', 'user', $staff->id, ['invitation' => $invite->id], $invite->branch_id);
            Desk::notify($issuer->id, 'Invitation accepted', $staff->name.' has joined the team.', '/desk/team', $invite->branch_id, 'staff.view');
        });

        return redirect('/staff/login')->with('success', 'Staff account activated. Sign in with your new password.');
    }

    public function assign(Request $request, int $id)
    {
        Desk::check('staff.assign_local_role');
        $actor = $request->user();
        abort_if($actor->id === $id, 403);
        $grants = $request->validate(['grants' => 'present|array', 'grants.*' => 'array|min:1', 'grants.*.*' => 'integer|min:1'])['grants'];
        $branch = Desk::branch();
        $wide = $actor->kind === 'owner';
        if (! $wide && $grants) {
            abort_unless(array_keys($grants) === [$branch], 403);
        }
        DB::transaction(function () use ($actor, $grants, $branch, $wide, $id) {
            VisitCalendar::lock();
            $person = User::where('kind', 'staff')->lockForUpdate()->findOrFail($id);
            $links = DB::table('branch_user_roles')->where('user_id', $id)->when(! $wide, fn ($q) => $q->where('branch_id', $branch));
            $old = (clone $links)->where('active', true)->get()->groupBy('branch_id')->map(fn ($group) => $group->pluck('role_id')->all())->all();
            if (! $wide) {
                abort_unless($old, 403);
                $this->fingerprint($actor, $old, 'staff.assign_local_role');
                if (! $grants) {
                    Desk::check('staff.suspend_local_access');
                }
            }
            $this->fingerprint($actor, $grants, 'staff.assign_local_role');
            $links->update(['active' => false]);
            $this->attach($id, $grants);
            DB::table('branches')->where('manager_id', $id)->when(! $wide, fn ($q) => $q->where('id', $branch))
                ->whereNotIn('id', array_keys($grants))->update(['manager_id' => null]);
            Access::invalidate($id);
            Desk::audit('staff.assign', 'user', $id, ['before' => $old, 'after' => $grants]);
            Desk::notify($person->id, 'Access changed', 'Your branch or role assignments were updated. Sign in again.', '/staff/login');
        });

        return back()->with('success', 'Access updated. The employee will need to sign in again.');
    }

    public function account(Request $request, int $id, string $action)
    {
        Desk::check($action === 'revoke' ? 'staff.reset_access' : 'staff.'.$action);
        abort_if($id === $request->user()->id, 403);
        abort_unless($request->user()->kind === 'owner', 403);
        DB::transaction(function () use ($id, $action) {
            VisitCalendar::lock();
            $staff = User::where('kind', 'staff')->lockForUpdate()->findOrFail($id);
            if ($action !== 'revoke') {
                $staff->forceFill(['active' => $action === 'reactivate'])->save();
            }
            $cancelled = 0;
            if ($action === 'suspend') {
                DB::table('branches')->where('manager_id', $id)->update(['manager_id' => null]);
                // A later reactivation must not bring back a suspended delegate's pending links.
                $cancelled = DB::table('staff_invitations')->where('issuer_id', $id)
                    ->whereNull('accepted_at')->whereNull('cancelled_at')
                    ->update(['cancelled_at' => now(), 'updated_at' => now()]);
            }
            Access::invalidate($id);
            Desk::audit('staff.'.$action, 'user', $id, ['invitations_cancelled' => $cancelled]);
            Desk::notify($id, 'Account access changed', 'Your access was updated. Contact your manager with any questions.', '/staff/login');
        }, 3);

        return back()->with('success', 'Staff access updated.');
    }
}
