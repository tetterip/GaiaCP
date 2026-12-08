<?php

namespace App\Filament\Clusters\Reports\Pages;

use App\Filament\Clusters\Reports\IncomeReportPage;
use App\Reports\IncomeForecast as Forecast;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/** Hosting revenue per server: accounts, recurring value and the renewals due ahead. */
class ServerRevenue extends IncomeReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static ?int $navigationSort = 5;

    protected static ?string $title = 'Server revenue';

    protected static ?string $slug = 'server-revenue';

    #[Url]
    public int $months = 12;

    public function mount(): void
    {
        $this->months = in_array($this->months, [6, 12, 24, 36], true) ? $this->months : 12;
    }

    public static function reportDescription(): string
    {
        return __('Hosting accounts on each server, what they bring in a month and a year, and the renewals due ahead.');
    }

    public function controls(): ?string
    {
        return 'filament.reports.horizon';
    }

    public function note(): ?string
    {
        $note = __('Active and suspended hosting accounts that renew, at their prices (before tax when tax is added on top). Per month and per year spread each price over its billing cycle.');

        if ((new Forecast)->serverCosts() > 0) {
            $note .= ' '.__('Monthly cost = what the server costs a month; profit = per month, or per year, minus that cost.');
        }

        return $note.' '.__('Next :count months = the renewals due from today to the end of the last month (this month included), at the price on each due date, without the ones already overdue. It follows the due dates, so it is rarely exactly the years × per year: an account paid every 2 years can fall due twice, and one already overdue or paid ahead has a due date fewer.', ['count' => $this->horizon()]);
    }

    protected function csvName(): string
    {
        return 'server-revenue.csv';
    }

    public function report(): array
    {
        $servers = (new Forecast)->byServer($this->horizon());
        $max = (int) $servers->max('yearly_cents');
        $ahead = __('Next :count months', ['count' => $this->horizon()]);
        // Cost and profit only once a server has a Monthly cost (Settings → Servers), next to the amounts they are taken from.
        $costs = $servers->contains(fn (array $s) => $s['cost_cents'] !== null);
        $monthly = fn (array $s) => $s['monthly_cents'] - (int) $s['cost_cents'];
        $yearly = fn (array $s) => $s['yearly_cents'] - 12 * (int) $s['cost_cents'];
        $totalCost = (int) $servers->sum('cost_cents');
        $cells = fn (array $s, callable $money, callable $bar) => [
            $money($s['monthly_cents']),
            ...($costs ? [$s['cost_cents'] === null ? null : $money($s['cost_cents']), $money($monthly($s))] : []),
            $bar($s['yearly_cents']),
            ...($costs ? [$money($yearly($s))] : []),
            $money($s['forecast_cents']),
        ];

        return [
            'columns' => [
                ['label' => __('Server')],
                ['label' => __('Accounts'), 'end' => true],
                ['label' => __('Per month'), 'end' => true],
                ...($costs ? [['label' => __('Monthly cost'), 'end' => true], ['label' => __('Profit per month'), 'end' => true]] : []),
                ['label' => __('Per year'), 'end' => true],
                ...($costs ? [['label' => __('Profit per year'), 'end' => true]] : []),
                ['label' => $ahead, 'end' => true],
            ],
            'rows' => $servers->map(fn (array $s) => [
                'cells' => [$s['server'], (string) $s['accounts'], ...array_map(fn (string|array|null $c) => $c ?? '', $cells($s, static::money(...), fn (int $c) => static::bar($c, $max)))],
            ])->all(),
            'totals' => [
                __('Total'), (string) $servers->sum('accounts'),
                ...$cells([
                    'monthly_cents' => (int) $servers->sum('monthly_cents'),
                    'yearly_cents' => (int) $servers->sum('yearly_cents'),
                    'forecast_cents' => (int) $servers->sum('forecast_cents'),
                    'cost_cents' => $totalCost,
                ], static::money(...), static::money(...)),
            ],
            'empty' => __('No active hosting accounts on a server.'),
            'csv' => $servers->map(fn (array $s) => [
                $s['server'], $s['accounts'], ...$cells($s, static::decimal(...), static::decimal(...)),
            ])->all(),
        ];
    }

    /** The months ahead, one of the choices offered. */
    private function horizon(): int
    {
        return in_array($this->months, [6, 12, 24, 36], true) ? $this->months : 12;
    }
}
