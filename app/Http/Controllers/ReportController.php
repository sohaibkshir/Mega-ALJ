<?php

namespace App\Http\Controllers;

use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(Request $request, ReportService $reportService): View
    {
        abort_unless($request->user()->hasPermission('reports.view'), 403);

        $from = $request->input('from', now()->startOfMonth()->format('Y-m-d'));
        $to = $request->input('to', now()->format('Y-m-d'));
        $canViewCost = $request->user()->hasPermission('products.view_cost');

        $report = $reportService->summary($from, $to, $canViewCost);

        return view('reports.index', compact('report', 'canViewCost'));
    }
}
