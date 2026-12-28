<?php

namespace App\Filament\Portal\Pages;

use App\Enums\AssignmentStatus;
use App\Filament\Portal\Concerns\ResolvesFreelancer;
use App\Models\Assignment;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;
use Livewire\Attributes\Url;

/**
 * My Assignments (quote section 2). The agency assigns; freelancers cannot browse or apply for work.
 */
class MyAssignments extends Page implements HasTable
{
    use InteractsWithTable;
    use ResolvesFreelancer;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'assignments';

    /** Statuses of a shift that is still to be worked. */
    private const OPEN = [AssignmentStatus::Assigned, AssignmentStatus::Confirmed];

    #[Url]
    public string $show = 'upcoming';

    public static function getNavigationLabel(): string
    {
        return __('My assignments');
    }

    public function getTitle(): string
    {
        return __('My assignments');
    }

    /** The signed-in freelancer's assignments joined to their shift, so lists can sort and filter by shift date. */
    public static function ownAssignments(string $profileId): Builder
    {
        return Assignment::query()
            ->select('assignments.*')
            ->join('shifts', 'shifts.id', '=', 'assignments.shift_id')
            ->where('assignments.freelancer_profile_id', $profileId)
            ->with(['shift.position.jobRole', 'shift.staffRequest.client', 'timesheet']);
    }

    /** Shifts still to be worked, including one that is running now. */
    public static function upcoming(string $profileId): Builder
    {
        return self::ownAssignments($profileId)->where('shifts.ends_at', '>=', now())->whereIn('assignments.status', self::OPEN);
    }

    /** @return list<TextColumn> */
    public static function columns(): array
    {
        return [
            TextColumn::make('shift.starts_at')->label(__('Date'))->dateTime('D j M Y')->weight('medium')
                ->description(fn (Assignment $record) => $record->shift->starts_at->timezone(FilamentTimezone::get())->format('H:i')
                    .' – '.$record->shift->ends_at->timezone(FilamentTimezone::get())->format('H:i')),
            TextColumn::make('position')->label(__('Position'))
                ->state(fn (Assignment $record) => $record->shift->position->jobRole->name())
                ->description(fn (Assignment $record) => $record->shift->staffRequest->client->company_name),
            TextColumn::make('shift.location')->label(__('Location'))->placeholder('—')->wrap()
                ->state(fn (Assignment $record) => $record->shift->location ?: $record->shift->staffRequest->location),
            TextColumn::make('status')->label(__('Status'))->badge(),
        ];
    }

    /**
     * What a freelancer needs to know about a shift, ready to print. Instructions come from the shift's own notes, never from
     * the customer's request text, which is internal to the agency.
     *
     * @return array<string, mixed>
     */
    public static function summary(Assignment $assignment): array
    {
        $shift = $assignment->shift;
        $start = $shift->starts_at->timezone(FilamentTimezone::get());

        return [
            'url' => AssignmentDetails::getUrl(['assignment' => $assignment->id]),
            'when' => $start->diffForHumans(['parts' => 1]),
            'day' => $start->translatedFormat('l j F'),
            'hours' => $start->format('H:i').' – '.$shift->ends_at->timezone(FilamentTimezone::get())->format('H:i'),
            'position' => $shift->position->jobRole->name(),
            'event' => $shift->staffRequest->title,
            'client' => $shift->staffRequest->client->company_name,
            'place' => $shift->location ?: $shift->staffRequest->location,
            'notes' => $shift->notes,
            'started' => $shift->starts_at->isPast(),
        ];
    }

    public function showList(string $show): void
    {
        $this->show = $show;
        $this->resetPage();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $id = self::freelancer()->id;

                // Upcoming: the next shift first. Past: the latest shift first, cancelled ones included.
                return $this->show === 'past'
                    ? self::ownAssignments($id)->where(fn (Builder $q) => $q->where('shifts.ends_at', '<', now())->orWhereNotIn('assignments.status', self::OPEN))->orderByDesc('shifts.starts_at')
                    : self::upcoming($id)->orderBy('shifts.starts_at');
            })
            ->columns([
                ...self::columns(),
                TextColumn::make('pay_rate')->label(__('Amount'))->placeholder('—')
                    ->formatStateUsing(fn (Assignment $record) => __(':amount per hour', ['amount' => Number::currency((float) $record->pay_rate, $record->currency, app()->getLocale())])),
            ])
            ->recordUrl(fn (Assignment $record) => AssignmentDetails::getUrl(['assignment' => $record->id]))
            ->emptyStateIcon('heroicon-o-briefcase')
            ->emptyStateHeading(__('No assignments to show'))
            ->emptyStateDescription(__('The agency will notify you here when you are assigned to a shift.'));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([View::make('filament.portal.assignment-tabs'), EmbeddedTable::make()]);
    }
}
