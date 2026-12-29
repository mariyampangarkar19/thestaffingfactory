<?php

namespace App\Actions\Freelancers;

use App\Audit\AuditLogger;
use App\Enums\MemberType;
use App\Exceptions\DomainRuleViolation;
use App\Models\FreelancerProfile;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationMail;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Emails a freelancer a link to join this workspace. Inviting the same email again sends a fresh link and ends the old one.
 */
final class InviteFreelancer
{
    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $tenant) {}

    public function handle(string $email, User $by, ?FreelancerProfile $profile = null): WorkspaceInvitation
    {
        $email = Str::lower(trim($email));

        $member = User::query()->where('email', $email)->first();
        if ($member !== null) {
            throw new DomainRuleViolation($member->member_type === MemberType::Freelancer
                ? __(':email is already a member of this workspace.', ['email' => $email])
                : __('This email already belongs to a staff account.'));
        }

        // Someone already in the agency's list keeps that record when they join.
        $profile ??= FreelancerProfile::query()->where('email', $email)->whereNull('user_id')->latest()->first();

        $token = Str::random(48);
        $invitation = WorkspaceInvitation::query()->whereNull('accepted_at')->where('email', $email)->first()
            ?? new WorkspaceInvitation(['email' => $email]);
        $invitation->forceFill([
            'freelancer_profile_id' => $profile?->id,
            'invited_by' => $by->id,
            'token_hash' => WorkspaceInvitation::hashToken($token),
            'sent_at' => now(),
            'expires_at' => now()->addDays(WorkspaceInvitation::VALID_DAYS),
            'code_hash' => null,
            'code_attempts' => 0,
        ])->save();

        $this->audit->log('freelancer.invited', $invitation);

        $agency = $this->tenant->require();
        Notification::route('mail', $email)->notify(
            (new WorkspaceInvitationMail($agency->name, route('filament.portal.join', ['workspace' => $agency->slug, 'token' => $token])))
                ->locale($agency->default_locale ?: app()->getLocale())
        );

        return $invitation;
    }

    public function cancel(WorkspaceInvitation $invitation): void
    {
        $this->audit->log('freelancer.invitation_cancelled', $invitation);
        $invitation->delete();
    }
}
