<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasRole(UserRole::Admin->value), 403);

        $logsQuery = Activity::query()
            ->with('causer:id,name,email')
            ->when($request->filled('search'), function ($q) use ($request): void {
                $search = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($sub) => $sub
                    ->where('description', 'like', $search)
                    ->orWhere('subject_type', 'like', $search)
                    ->orWhereHas('causer', fn ($u) => $u->where('name', 'like', $search)));
            })
            ->latest('id');

        $logs = $this->paginateWithPerPage($logsQuery, $request, 15)
            ->through(fn (Activity $a): array => [
                'id' => $a->id,
                'description' => $a->description,
                'subject_type' => class_basename((string) $a->subject_type),
                'subject_id' => $a->subject_id,
                'causer_name' => $a->causer?->name ?? 'Sistem',
                'properties' => $a->properties?->toArray() ?? [],
                'created_at' => $a->created_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
            ]);

        return Inertia::render('Admin/AuditLogs/Index', [
            'logs' => $logs,
            'filters' => $request->only('search'),
        ]);
    }
}
