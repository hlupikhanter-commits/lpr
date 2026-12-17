<?php

namespace App\Http\Controllers;

use App\Http\Requests\LinkRequest;
use App\Models\Poll;
use App\Models\ShortLink;
use App\Services\ShortLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LinkController extends Controller
{
    public function index(Poll $poll)
    {
        return view('admin.links', ['poll' => $poll, 'links' => $poll->links()->latest('id')->get()]);
    }

    public function store(LinkRequest $request, Poll $poll, ShortLinks $links)
    {
        $link = $links->create($poll, $request->validated());

        return to_route('links.index', $poll)->with([
            'notice' => 'Короткая ссылка создана.',
            'created_link' => route('public.poll', $link->code),
        ]);
    }

    public function toggle(Request $request, Poll $poll, ShortLink $link)
    {
        $request->attributes->set('audit_action', 'toggle');
        DB::transaction(function () use ($poll, $link) {
            Poll::lockForUpdate()->findOrFail($poll->id);
            $link = $poll->links()->lockForUpdate()->findOrFail($link->id);
            $link->update(['active' => ! $link->active]);
        }, 3);

        return back()->with('notice', 'Статус ссылки изменён.');
    }

    public function destroy(Poll $poll, ShortLink $link)
    {
        DB::transaction(function () use ($poll, $link) {
            Poll::lockForUpdate()->findOrFail($poll->id);
            $poll->links()->lockForUpdate()->findOrFail($link->id)->delete();
        }, 3);

        return back()->with('notice', 'Ссылка удалена.');
    }
}
