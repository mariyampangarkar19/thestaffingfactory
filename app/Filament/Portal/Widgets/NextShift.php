<?php

namespace App\Filament\Portal\Widgets;

use App\Filament\Portal\Concerns\ResolvesFreelancer;
use App\Filament\Portal\Pages\MyAssignments;
use App\Filament\Portal\Pages\MyTimesheets;
use Filament\Widgets\Widget;

/**
 * The top of the freelancer's home screen: hours still to submit, then the next shift in large print.
 */
class NextShift extends Widget
{
    use ResolvesFreelancer;

    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.portal.widgets.next-shift';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $profile = self::freelancer();

        $next = MyAssignments::upcoming($profile->id)
            ->orderBy('shifts.starts_at')
            ->first();

        return [
            'toSubmit' => MyTimesheets::awaitingHours($profile->id)->count(),
            'timesheetsUrl' => MyTimesheets::getUrl(),
            'next' => $next === null ? null : MyAssignments::summary($next),
        ];
    }
}
