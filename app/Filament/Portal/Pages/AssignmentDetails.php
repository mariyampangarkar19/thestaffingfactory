<?php

namespace App\Filament\Portal\Pages;

use App\Filament\Portal\Concerns\ResolvesFreelancer;
use App\Models\Assignment;
use App\Support\Duration;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * One assignment in full: when, where, what to bring, the pay, and the state of the hours. Opened from the lists and the calendar.
 */
class AssignmentDetails extends Page
{
    use ResolvesFreelancer;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'assignments/{assignment}';

    protected string $view = 'filament.portal.assignment';

    #[Locked]
    public string $assignmentId = '';

    public function mount(string $assignment): void
    {
        abort_unless(Str::isUuid($assignment), 404);

        $this->assignmentId = $assignment;
        $this->assignment();
    }

    public function getTitle(): string|Htmlable
    {
        return __('Assignment details');
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [MyAssignments::getUrl() => __('My assignments'), __('Details')];
    }

    /** Owner-scoped: someone else's assignment is simply not found. */
    private function assignment(): Assignment
    {
        return MyAssignments::ownAssignments(self::freelancer()->id)->where('assignments.id', $this->assignmentId)->firstOrFail();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $assignment = $this->assignment();
        $timesheet = $assignment->timesheet;

        return [
            'shift' => MyAssignments::summary($assignment),
            'status' => $assignment->status,
            'pay' => $assignment->pay_rate === null ? null
                : Number::currency((float) $assignment->pay_rate, $assignment->currency, app()->getLocale()),
            'break' => $assignment->shift->break_minutes,
            'timesheet' => $timesheet,
            'hours' => $timesheet ? Duration::format($timesheet->approved_minutes ?? $timesheet->submitted_minutes) : null,
            'awaitingHours' => MyTimesheets::awaitingHours($assignment->freelancer_profile_id)->where('assignments.id', $assignment->id)->exists(),
        ];
    }
}
