<?php

namespace App\Http\Controllers\API\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\ReportService;
use App\Services\Sales\LocalDay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Sales reports (report-view) and the dashboard's "today" (report-view | register-use).
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    // GET /reports/sales?date_from=&date_to=&location_id=&terminal_id=&user_id=  (dates: the store's days, ≤ 366 apart)
    public function sales(Request $request): JsonResponse
    {
        $f = $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'location_id' => ['nullable', 'integer'],
            'terminal_id' => ['nullable', 'integer'],
            'user_id' => ['nullable', 'integer'],
        ]);
        if (LocalDay::start($f['date_from'])->diffInDays(LocalDay::start($f['date_to'])) > 366) {
            return response()->json(['message' => 'Choose at most a year.'], 422);
        }

        return response()->json(['data' => $this->reports->sales($f)]);
    }

    // GET /reports/journal?date_from=&date_to=&terminal_id=&location_id= → e-journal-<from>-<to>.csv (every document)
    public function journal(Request $request): StreamedResponse
    {
        $f = $this->exportFilters($request);

        return $this->csv("e-journal-{$f['date_from']}-{$f['date_to']}.csv", ReportService::JOURNAL_HEADER, $this->reports->journal($f));
    }

    // GET /reports/daily-sales?date_from=&date_to=&terminal_id=&location_id= → daily-sales-<from>-<to>.csv (per day per terminal)
    public function dailySales(Request $request): StreamedResponse
    {
        $f = $this->exportFilters($request);

        return $this->csv("daily-sales-{$f['date_from']}-{$f['date_to']}.csv", ReportService::DAILY_HEADER, $this->reports->dailySummary($f));
    }

    /**
     * @return array<string, mixed>
     */
    private function exportFilters(Request $request): array
    {
        return $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'terminal_id' => ['nullable', 'integer'],
            'location_id' => ['nullable', 'integer'],
        ]);
    }

    /**
     * @param  array<int, string>  $header
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    private function csv(string $name, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // GET /reports/today?location_id=
    public function today(Request $request): JsonResponse
    {
        $request->validate(['location_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $this->reports->today($request->integer('location_id') ?: null)]);
    }
}
