<?php

namespace App\Http\Controllers;

use App\Http\Requests\AuditRequest;
use App\Models\AuditEntry;
use App\Models\User;
use App\Support\ResponseFilters;

class AuditController extends Controller
{
    public function index(AuditRequest $request)
    {
        $filters = $request->validated();
        $query = ResponseFilters::dates(AuditEntry::with('user'), $filters, 'occurred_at');
        foreach (['user_id', 'entity'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        return view('admin.audit', [
            'filters' => $filters,
            'entries' => $query->latest('occurred_at')->latest('id')->paginate(20)->withQueryString(),
            'users' => User::orderBy('login')->get(),
            'entities' => AuditEntry::distinct()->orderBy('entity')->pluck('entity'),
        ]);
    }
}
