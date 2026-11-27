<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request, SettingsService $settings): View
    {
        $request->validate(['action' => ['nullable', 'string', 'max:64'], 'q' => ['nullable', 'string', 'max:100']]);

        $logs = AuditLog::with('actor')
            ->when($request->query('action'), fn ($q, $v) => $q->where('action', 'like', addcslashes($v, '%_\\').'%'))
            ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->whereHas('actor', fn ($a) => $a->where('name', 'like', '%'.addcslashes($v, '%_\\').'%')))
            ->latest('id')->paginate($this->perPage($request, 25))->withQueryString();

        return view('admin.audit', [
            'logs' => $logs,
            'filters' => $request->only('action', 'q'),
            'actions' => AuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action'),
            'timezone' => $settings->timezone(),
        ]);
    }
}
