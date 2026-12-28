<?php

namespace App\Filament\Portal\Widgets;

use App\Filament\Portal\Concerns\ResolvesFreelancer;
use App\Filament\Portal\Pages\AssignmentDetails;
use App\Filament\Portal\Pages\MyAssignments;
use App\Models\Assignment;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class NextAssignments extends TableWidget
{
    use ResolvesFreelancer;

    protected static ?int $sort = 20;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('After that'))
            ->query(fn () => self::later(self::freelancer()->id)->orderBy('shifts.starts_at')->limit(3))
            ->columns(MyAssignments::columns())
            ->paginated(false)
            ->recordUrl(fn (Assignment $record) => AssignmentDetails::getUrl(['assignment' => $record->id]));
    }

    /** Hidden when there is nothing beyond the shift already shown in large print. */
    public static function canView(): bool
    {
        return self::later(self::freelancer()->id)->exists();
    }

    /** Every coming shift except the first one, which NextShift shows. */
    private static function later(string $profileId): Builder
    {
        $next = MyAssignments::upcoming($profileId)->orderBy('shifts.starts_at')->value('assignments.id');

        return MyAssignments::upcoming($profileId)->when($next, fn (Builder $q) => $q->where('assignments.id', '!=', $next));
    }
}
