<?php

namespace App\Http\Controllers;

use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    private const REPORT_TITLES = [
        'sales' => 'ملخص المبيعات',
        'cashbox' => 'الصندوق',
        'debts' => 'الديون',
        'maintenance' => 'الصيانة والشكاوى',
        'shortages' => 'نواقص المخزون',
        'expenses' => 'المصروفات',
    ];

    public function index(Request $request, ReportService $reportService): View
    {
        abort_unless($request->user()->hasPermission('reports.view'), 403);

        [$from, $to] = $this->period($request);
        $canViewCost = $request->user()->hasPermission('products.view_cost');

        $report = $reportService->summary($from, $to, $canViewCost);

        return view('reports.index', compact('report', 'canViewCost'));
    }

    public function print(Request $request, string $reportType, ReportService $reportService): View
    {
        abort_unless($request->user()->hasPermission('reports.view'), 403);
        abort_unless(array_key_exists($reportType, self::REPORT_TITLES), 404);

        [$from, $to] = $this->period($request);
        $canViewCost = $request->user()->hasPermission('products.view_cost');
        $report = $reportService->summary($from, $to, $canViewCost);
        $reportTitle = self::REPORT_TITLES[$reportType];
        $printedAt = now();
        $employeeName = $request->user()->name;

        return view('reports.print', compact(
            'report',
            'reportType',
            'reportTitle',
            'printedAt',
            'employeeName',
            'canViewCost',
        ));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function period(Request $request): array
    {
        $request->merge([
            'from' => $request->input('from', now()->startOfMonth()->format('Y-m-d')),
            'to' => $request->input('to', now()->format('Y-m-d')),
        ]);

        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return [$data['from'], $data['to']];
    }
}
