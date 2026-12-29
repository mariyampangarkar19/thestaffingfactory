<?php

namespace App\Actions\Freelancers;

use App\Audit\AuditLogger;
use App\Enums\FreelancerStatus;
use App\Enums\MemberType;
use App\Enums\Role;
use App\Exceptions\DomainRuleViolation;
use App\Models\Account;
use App\Models\FreelancerProfile;
use App\Models\PortalUser;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\DB;

/**
 * Makes a freelancer's account a member of the current workspace.
 */
final class JoinWorkspace
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Accept an invitation. The caller has already confirmed the email with a one-time code.
     *
     * @param  array{first_name: string, last_name: string, phone?: ?string, password: string}|null  $newAccount  null when the person already has an account
     */
    public function accept(WorkspaceInvitation $invitation, ?array $newAccount = null): PortalUser
    {
        return DB::transaction(function () use ($invitation, $newAccount): PortalUser {
            $invitation = WorkspaceInvitation::query()->open()->lockForUpdate()->find($invitation->id)
                ?? throw new DomainRuleViolation(__('This invitation is no longer valid. Ask the agency to send a new one.'));

            $account = Account::findByVerifiedEmail($invitation->email);
            if ($account === null) {
                $account = Account::register([...($newAccount ?? throw new DomainRuleViolation(__('Fill in your details to finish.'))), 'email' => $invitation->email]);
            }

            $profile = $invitation->freelancerProfile()->whereNull('user_id')->first();
            $member = $this->add($account, $profile);

            if ($member->freelancerProfile->status !== FreelancerStatus::Approved) {
                $member->freelancerProfile->forceFill([
                    'status' => FreelancerStatus::Approved, 'approved_at' => now(), 'approved_by' => $invitation->invited_by,
                ])->save();
            }

            $invitation->forceFill(['accepted_at' => now(), 'code_hash' => null])->save();
            $this->audit->log('freelancer.joined', $member->freelancerProfile, [], 'user', $member->id);

            return $member;
        });
    }

    /** Member row, role and freelancer record for this workspace. */
    public function add(Account $account, ?FreelancerProfile $profile = null): PortalUser
    {
        if (User::query()->where('email', $account->email)->exists()) {
            throw new DomainRuleViolation(__(':email is already a member of this workspace.', ['email' => $account->email]));
        }

        $user = new User(['name' => $profile?->fullName() ?: $account->fullName(), 'email' => $account->email, 'phone' => $account->phone]);
        $user->forceFill(['member_type' => MemberType::Freelancer, 'account_id' => $account->id, 'email_verified_at' => $account->email_verified_at])->save();
        $user->assignRole(Role::Freelancer->value);

        $profile ??= new FreelancerProfile([
            'first_name' => $account->first_name, 'last_name' => $account->last_name, 'email' => $account->email,
            'phone' => $account->phone, 'source' => 'invitation', 'consented_at' => now(), 'status' => FreelancerStatus::Approved,
        ]);
        $profile->user()->associate($user);
        $profile->save();

        return PortalUser::query()->findOrFail($user->id);
    }
}
