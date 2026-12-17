<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportRequest;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Services\PollStatistics;
use App\Services\ResponseExport;
use App\Support\ResponseFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function responses(ReportRequest $request, Poll $poll)
    {
        $filters = $request->validated();
        $responses = ResponseFilters::apply($poll->responses()->getQuery(), $filters)
            ->with(['link', 'answers.choices'])->orderByDesc('submitted_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return view('admin.responses', [
            'poll' => $poll,
            'filters' => $filters,
            'responses' => $responses,
            'links' => $poll->links()->withTrashed()->orderBy('title')->get(),
        ]);
    }

    public function export(ReportRequest $request, Poll $poll, ResponseExport $export)
    {
        return $export->download($poll, $request->validated());
    }

    public function exclude(Request $request, Poll $poll, PollResponse $response)
    {
        $request->attributes->set('audit_action', 'toggle_exclusion');
        DB::transaction(function () use ($poll, $response) {
            Poll::lockForUpdate()->findOrFail($poll->id);
            $response = $poll->responses()->lockForUpdate()->findOrFail($response->id);
            $response->update(['excluded' => ! $response->excluded]);
        }, 3);

        return back()->with('notice', 'Отметка исключения изменена.');
    }

    public function stats(ReportRequest $request, Poll $poll, PollStatistics $statistics)
    {
        $filters = $request->safe()->except('suspicious');
        $poll->load('questions.options');

        return view('admin.stats', [
            'poll' => $poll,
            'filters' => $filters,
            'stats' => $statistics->calculate($poll, $filters),
            'links' => $poll->links()->withTrashed()->orderBy('title')->get(),
        ]);
    }

    public function api(ReportRequest $request, Poll $poll, PollStatistics $statistics)
    {
        return response()->json($statistics->calculate($poll, $request->safe()->except('suspicious')));
    }
}
