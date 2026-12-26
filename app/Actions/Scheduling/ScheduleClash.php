<?php

namespace App\Actions\Scheduling;

use App\Enums\AssignmentStatus;
use App\Exceptions\DomainRuleViolation;
use App\Models\Assignment;
use App\Models\FreelancerProfile;
use App\Models\Shift;

/**
 * One person cannot be on two shifts at the same time.
 * Call inside a transaction: the person's row stays locked until it ends, so two operators cannot book them at the same moment.
 */
final class ScheduleClash
{
    public static function refuse(string $freelancerId, Shift $shift): void
    {
        $freelancer = FreelancerProfile::query()->lockForUpdate()->findOrFail($freelancerId);

        $clash = Assignment::query()
            ->where('freelancer_profile_id', $freelancer->id)
            ->where('shift_id', '!=', $shift->id)
            ->whereIn('status', [AssignmentStatus::Assigned, AssignmentStatus::Confirmed])
            ->whereHas('shift', fn ($q) => $q->where('starts_at', '<', $shift->ends_at)->where('ends_at', '>', $shift->starts_at))
            ->exists();

        if ($clash) {
            throw new DomainRuleViolation(__(':name already has another shift at that time.', ['name' => $freelancer->fullName()]));
        }
    }
}
