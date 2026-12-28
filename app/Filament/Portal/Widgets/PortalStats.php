<?php

namespace App\Filament\Portal\Widgets;

use App\Actions\Payments\CreatePayment;
use App\Enums\PaymentStatus;
use App\Filament\Portal\Concerns\ResolvesFreelancer;
use App\Filament\Portal\Pages\MyPayments;
use App\Models\Payment;
use App\Models\Timesheet;
use App\Support\Duration;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;

class PortalStats extends StatsOverviewWidget
{
    use ResolvesFreelancer;

    protected static ?int $sort = 10;

    protected ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    /** @var int | array<string, ?int> | null */
    protected int|array|null $columns = ['default' => 2];

    protected function getStats(): array
    {
        $profile = self::freelancer();
        $payable = CreatePayment::payable($profile->id)->with('assignment')->get();
        $minutes = (int) $payable->sum('approved_minutes');

        // One amount per currency; almost always there is only one.
        $earned = $payable->filter(fn (Timesheet $t) => $t->assignment->pay_rate !== null)
            ->groupBy('assignment.currency')
            ->map(fn (Collection $sheets, string $currency) => Number::currency(
                $sheets->sum(fn (Timesheet $t) => (float) CreatePayment::earnings($t->payableMinutes(), (string) $t->assignment->pay_rate)), $currency, app()->getLocale(),
            ));

        $lastPaid = Payment::query()->where('freelancer_profile_id', $profile->id)
            ->where('status', PaymentStatus::Paid)->latest('paid_at')->first();

        return [
            Stat::make(__('Approved, to be paid'), $earned->isEmpty() ? '—' : $earned->implode(' + '))
                ->description($minutes > 0 ? __(':hours approved', ['hours' => Duration::format($minutes)]) : __('Nothing waiting'))
                ->url(MyPayments::getUrl()),
            Stat::make(__('Last payment'), $lastPaid ? Number::currency((float) $lastPaid->amount, $lastPaid->currency, app()->getLocale()) : '—')
                ->description($lastPaid?->paid_at?->translatedFormat('j M Y'))
                ->url(MyPayments::getUrl()),
        ];
    }
}
