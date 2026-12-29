<?php

namespace App\Actions\Freelancers;

use App\Audit\AuditLogger;
use App\Enums\FreelancerStatus;
use App\Exceptions\DomainRuleViolation;
use App\Models\FreelancerProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Approving a registration invites the freelancer to their portal (quote: registration workflow, steps 3-4).
 */
final class ApproveFreelancer
{
    public function __construct(private readonly AuditLogger $audit, private readonly InviteFreelancer $invite) {}

    public function handle(FreelancerProfile $profile, User $approver): FreelancerProfile
    {
        if ($profile->status === FreelancerStatus::Approved) {
            return $profile;
        }

        if (blank($profile->email)) {
            throw new DomainRuleViolation(__('Add an email address first: the freelancer needs it to sign in to the portal.'));
        }

        DB::transaction(function () use ($profile, $approver): void {
            $profile->forceFill([
                'status' => FreelancerStatus::Approved,
                'approved_at' => now(),
                'approved_by' => $approver->id,
            ])->save();

            $this->audit->log('freelancer.approved', $profile);

            if ($profile->user_id === null) {
                $this->invite->handle($profile->email, $approver, $profile);
            }
        });

        return $profile;
    }
}
