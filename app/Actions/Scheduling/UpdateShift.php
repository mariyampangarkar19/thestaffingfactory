<?php

namespace App\Actions\Scheduling;

use App\Enums\AssignmentStatus;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;

/**
 * Changes a shift. New times are refused when someone already on it would be on two shifts at once.
 */
final class UpdateShift
{
    /** @param array<string, mixed> $data */
    public function handle(Shift $shift, array $data): Shift
    {
        return DB::transaction(function () use ($shift, $data): Shift {
            Shift::query()->lockForUpdate()->findOrFail($shift->id);
            $shift->fill($data);

            if ($shift->isDirty(['starts_at', 'ends_at'])) {
                $shift->assignments()
                    ->whereIn('status', [AssignmentStatus::Assigned, AssignmentStatus::Confirmed])
                    ->orderBy('freelancer_profile_id')
                    ->pluck('freelancer_profile_id')
                    ->each(fn (string $id) => ScheduleClash::refuse($id, $shift));
            }

            $shift->save();

            return $shift;
        });
    }
}
