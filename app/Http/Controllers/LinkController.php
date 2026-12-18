<?php

namespace App\Http\Controllers;

use App\Http\Requests\LinkRequest;
use App\Models\Poll;
use App\Models\ShortLink;
use App\Services\PollEditor;
use App\Services\ShortLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LinkController extends Controller
{
    public function index(Poll $poll)
    {
        return view('admin.links', [
            'poll' => $poll,
            'links' => $poll->links()->latest('id')->get(),
            'availability' => ShortLinks::availability($poll),
        ]);
    }

    public function store(LinkRequest $request, Poll $poll, ShortLinks $links)
    {
        $link = DB::transaction(function () use ($request, $poll, $links) {
            if ($request->boolean('publish')) {
                app(PollEditor::class)->transition($poll, 'published');
            }

            return $links->create($poll, $request->validated());
        }, 3);

        return to_route('links.index', $poll)->with([
            'notice' => $request->boolean('publish') ? 'Опрос опубликован. Ссылка создана.' : 'Короткая ссылка создана.',
            'created_link' => ShortLinks::publicUrl($link),
            'link_ready' => ShortLinks::availability($poll->refresh()) === null,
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
