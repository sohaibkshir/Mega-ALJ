<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('view-audit-log');

        $logs = AuditLog::query()
            ->with('user:id,name,username')
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->string('action')))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $users = User::query()->orderBy('name')->get(['id', 'name']);

        return view('audit.index', compact('logs', 'users'));
    }
}
