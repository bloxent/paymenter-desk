<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Admin\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\BloxentDesk\Models\Matter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What came in during a year and how it ended, ready for a report of your own. */
class Year extends Page
{
    protected string $view = 'bxdesk::year';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-bar-chart-2-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Desk';

    protected static ?string $title = 'The year';

    protected static ?string $slug = 'bloxent-desk-year';

    protected static ?int $navigationSort = 3;

    #[Url]
    public ?int $year = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxdesk.view');
    }

    /** The middle one, so a single case that took weeks does not change it. */
    public static function middle(Collection $hours): ?float
    {
        return $hours->isEmpty() ? null : round((float) $hours->median(), 1);
    }

    public static function said(?float $hours): string
    {
        return match (true) {
            $hours === null => 'None yet',
            $hours < 1 => max(1, (int) round($hours * 60)).' min',
            $hours < 48 => rtrim(rtrim(number_format($hours, 1), '0'), '.').' h',
            default => rtrim(rtrim(number_format($hours / 24, 1), '0'), '.').' days',
        };
    }

    public static function numbers(int $year): array
    {
        $all = Matter::with(['topic', 'lines' => fn ($q) => $q->where('who', 'word')->where('text', 'paused')])->whereBetween('created_at', [now()->setDate($year, 1, 1)->startOfDay(), now()->setDate($year, 12, 31)->endOfDay()])->get();
        $hours = fn (Collection $some, string $to): Collection => $some->filter(fn (Matter $one): bool => $one->$to !== null)->map(fn (Matter $one): float => $one->created_at->diffInMinutes($one->$to) / 60)->values();
        $rows = $all->groupBy(fn (Matter $one): string => $one->kind.'|'.($one->topic?->called('en') ?? 'Deleted topic'))->sortKeysDesc()->map(fn (Collection $some, string $key): array => [
            'kind' => explode('|', $key, 2)[0], 'topic' => explode('|', $key, 2)[1], 'came' => $some->count(), 'open' => $some->where('state', '!=', 'closed')->count(),
            'results' => collect(Matter::RESULTS)->map(fn (string $name, string $code): int => $some->where('result', $code)->count())->all(),
            'first' => self::middle($hours($some, 'first_at')), 'closed' => self::middle($hours($some, 'closed_at')),
        ])->values();

        return [
            'rows' => $rows, 'came' => $all->count(), 'reports' => $all->where('kind', 'report')->count(), 'open' => $all->where('state', '!=', 'closed')->count(),
            'first' => self::middle($hours($all, 'first_at')), 'closed' => self::middle($hours($all, 'closed_at')),
            'paused' => $all->whereNotNull('paused_at')->count(), 'alone' => $all->filter(fn (Matter $one): bool => $one->lines->contains(fn ($line): bool => $line->user_id === null))->count(), 'objects' => $all->where('objects', true)->count(),
        ];
    }

    public function save(): StreamedResponse
    {
        $year = $this->year ?: now()->year;
        $rows = self::numbers($year)['rows'];

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Kind', 'About', 'Came', 'Still open', ...array_values(Matter::RESULTS), 'Hours to the first answer', 'Hours to the end'], ',', '"', '');
            foreach ($rows as $row) {
                // A name that starts like a formula would be run by a spreadsheet.
                $name = preg_match('~^[=+\-@\t\r]~', $row['topic']) ? "'".$row['topic'] : $row['topic'];
                fputcsv($out, [$row['kind'], $name, $row['came'], $row['open'], ...array_values($row['results']), $row['first'], $row['closed']], ',', '"', '');
            }
            fclose($out);
        }, "desk-$year.csv", ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    protected function getViewData(): array
    {
        $first = Matter::min('created_at');
        $years = range(now()->year, $first ? (int) substr((string) $first, 0, 4) : now()->year);
        $this->year = in_array($this->year, $years, true) ? $this->year : now()->year;

        return ['years' => $years, 'is' => self::numbers($this->year)];
    }
}
