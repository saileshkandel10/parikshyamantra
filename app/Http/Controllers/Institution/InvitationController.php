<?php

namespace App\Http\Controllers\Institution;

use App\Domain\Identity\Roles;
use App\Domain\Institution\InstitutionService;
use App\Http\Controllers\Controller;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Organization invitation acceptance. Existing accounts attach a
 * membership to the SAME account (never duplicated); new emails
 * register once here and gain the membership + global role.
 */
class InvitationController extends Controller
{
    public function __construct(private InstitutionService $service, private AuditLogger $audit) {}

    private function findInvitation(string $token): OrganizationInvitation
    {
        $invitation = OrganizationInvitation::with(['organization', 'role'])
            ->where('token_hash', hash('sha256', $token))->first();
        abort_unless($invitation, 404, 'Invitation not found.');
        if ($invitation->status === 'pending' && $invitation->expires_at->isPast()) {
            $invitation->update(['status' => 'expired']);
        }

        return $invitation;
    }

    public function show(Request $r, string $token): Response
    {
        $invitation = $this->findInvitation($token);

        return Inertia::render('Institution/InvitationAccept', [
            'token' => $token,
            'invitation' => [
                'organization' => $invitation->organization->only(['name', 'slug', 'district']),
                'email' => $invitation->email,
                'membership_role' => $invitation->membership_role,
                'role_name' => $invitation->role?->name,
                'status' => $invitation->status,
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ],
            'accountExists' => User::where('email', $invitation->email)->exists(),
            'signedInAs' => $r->user()?->email,
        ]);
    }

    public function accept(Request $r, string $token): RedirectResponse
    {
        $invitation = $this->findInvitation($token);
        abort_unless($invitation->isPending(), 422, 'This invitation is no longer valid.');

        $user = $r->user();
        if ($user) {
            abort_unless(strtolower($user->email) === strtolower($invitation->email), 403,
                'This invitation was sent to a different email address. Sign in with that account.');
        } else {
            $data = $r->validate([
                'name' => 'required|string|max:255',
                'phone' => 'nullable|string|max:20',
                'password' => ['required', 'confirmed', Password::min(8)],
            ]);
            abort_if(User::where('email', $invitation->email)->exists(), 422,
                'An account with this email already exists. Please sign in, then open the invitation link again.');
            $user = DB::transaction(function () use ($data, $invitation) {
                $user = new User([
                    'name' => $data['name'],
                    'email' => $invitation->email,
                    'phone' => $data['phone'] ?? null,
                    'password' => Hash::make($data['password']),
                    'status' => 'active',
                ]);
                // Email proven by the invitation token.
                $user->forceFill(['email_verified_at' => now()])->save();
                $user->assignRole(Roles::STUDENT);

                return $user;
            });
            Auth::login($user);
        }

        DB::transaction(function () use ($invitation, $user) {
            $this->service->attachMember(
                $invitation->organization, $user,
                $invitation->membership_role, $invitation->role
            );
            $invitation->update([
                'status' => 'accepted', 'accepted_at' => now(), 'accepted_by' => $user->id,
            ]);
        });
        $this->audit->log('institution.invitation-accepted', $user, $invitation->organization, null,
            ['invitation_id' => $invitation->id]);

        $destination = match ($invitation->membership_role) {
            'student' => route('student.institutions.index'),
            'teacher' => route('teacher.dashboard'),
            default => route('institution.org.dashboard', $invitation->organization->slug),
        };

        return redirect($destination)
            ->with('success', "Welcome to {$invitation->organization->name}.");
    }
}
