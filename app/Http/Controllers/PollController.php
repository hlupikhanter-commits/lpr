<?php

namespace App\Http\Controllers;

use App\Http\Requests\PollIndexRequest;
use App\Http\Requests\PollRequest;
use App\Models\Category;
use App\Models\Poll;
use App\Services\PollEditor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PollController extends Controller
{
    public function index(PollIndexRequest $request)
    {
        return $this->listing($request, false);
    }

    public function trash(PollIndexRequest $request)
    {
        return $this->listing($request, true);
    }

    private function listing(PollIndexRequest $request, bool $trash)
    {
        $filters = $request->validated();
        $query = Poll::with('category');
        if ($trash) {
            $query->onlyTrashed();
        }

        foreach (['category_id', 'status'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['q'])) {
            $literal = strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']);
            $query->whereRaw("title LIKE ? ESCAPE '!'", ["%{$literal}%"]);
        }
        [$column, $direction] = match ($filters['sort'] ?? 'recent') {
            'oldest' => ['created_at', 'asc'],
            'most' => ['responses_count', 'desc'],
            'fewest' => ['responses_count', 'asc'],
            default => ['created_at', 'desc'],
        };

        return view('admin.polls.index', [
            'polls' => $query->orderBy($column, $direction)->orderBy('id', $direction)->paginate(10)->withQueryString(),
            'categories' => Category::orderBy('title')->get(),
            'filters' => $filters,
            'trash' => $trash,
        ]);
    }

    public function show(Poll $poll)
    {
        return view('admin.polls.show', ['poll' => $poll->load('category', 'questions.options')]);
    }

    public function create()
    {
        return $this->form(new Poll);
    }

    public function edit(Poll $poll)
    {
        return $this->form($poll);
    }

    private function form(Poll $poll)
    {
        $poll->load('questions.options');
        $questions = $poll->questions->map(fn ($question) => $question->only(['id', 'type', 'text', 'required', 'min_choices', 'max_choices', 'scale_max']) +
            ['options' => $question->options->map->only(['id', 'text'])->all()]
        )->all();

        return view('admin.polls.form', [
            'poll' => $poll,
            'categories' => Category::orderBy('title')->get(),
            'questions' => $questions,
        ]);
    }

    public function store(PollRequest $request, PollEditor $editor)
    {
        $poll = $editor->save($request->validated(), null);

        return to_route('polls.show', $poll)->with('notice', 'Опрос создан.');
    }

    public function update(PollRequest $request, Poll $poll, PollEditor $editor)
    {
        $editor->save($request->validated(), $poll);

        return to_route('polls.show', $poll)->with('notice', 'Опрос обновлён.');
    }

    public function publish(Request $request, Poll $poll, PollEditor $editor)
    {
        $request->attributes->set('audit_action', 'publish');
        $editor->transition($poll, 'published');

        return to_route($request->input('return_to') === 'links' ? 'links.index' : 'polls.show', $poll)
            ->with('notice', 'Опрос опубликован.');
    }

    public function close(Request $request, Poll $poll, PollEditor $editor)
    {
        $request->attributes->set('audit_action', 'close');
        $editor->transition($poll, 'closed');

        return to_route('polls.show', $poll)->with('notice', 'Опрос закрыт.');
    }

    public function copy(Request $request, Poll $poll, PollEditor $editor)
    {
        $request->attributes->set('audit_action', 'copy');

        return to_route('polls.show', $editor->copy($poll))->with('notice', 'Копия опроса создана.');
    }

    public function destroy(Poll $poll)
    {
        DB::transaction(fn () => Poll::lockForUpdate()->findOrFail($poll->id)->delete(), 3);

        return to_route('polls.index')->with('notice', 'Опрос удалён.');
    }
}
