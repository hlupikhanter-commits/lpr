<?php

namespace App\Services;

use App\Http\Requests\SubmissionRequest;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Models\ShortLink;
use App\Support\PollTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Participation
{
    public const COOKIE = 'poll_browser';

    public const SECONDS_PER_QUESTION = 5;

    public function browser(Request $request): string
    {
        $id = $request->cookie(self::COOKIE) ?? $request->session()->get('poll_browser');
        if (! is_string($id) || ! preg_match('/^[a-f0-9]{64}$/D', $id)) {
            $id = bin2hex(random_bytes(32));
        }
        $request->session()->put('poll_browser', $id);
        Cookie::queue(cookie(self::COOKIE, $id, 525600, '/', null, config('session.secure') ?? $request->isSecure(), true, false, 'lax'));

        return hash('sha256', $id);
    }

    public function open(Request $request, string $code, string $browser): array
    {
        return $this->withLockedLink($code, function (ShortLink $link, Poll $poll) use ($request, $browser) {
            if ($message = $this->gate($link, $poll, $browser)) {
                return ['message' => $message];
            }

            $visit = DB::table('link_visits')->where(['short_link_id' => $link->id, 'browser_hash' => $browser]);
            $last = $visit->value('last_seen_at');
            if ($last === null || now()->subMinutes(30)->gte($last)) {
                DB::table('link_visits')->updateOrInsert(
                    ['short_link_id' => $link->id, 'browser_hash' => $browser],
                    ['last_seen_at' => now()],
                );
                $link->increment('visits_count');
            }

            $poll->load('category', 'questions.options');
            $forms = $request->session()->get('poll_forms', []);
            $retry = $request->old('form_token');
            if (is_string($retry) && isset($forms[$retry]) && $forms[$retry]['link'] === $link->id) {
                $token = $retry;
            } else {
                $token = bin2hex(random_bytes(32));
                $forms[$token] = [
                    'link' => $link->id,
                    'browser' => $browser,
                    'issued_at' => now()->timestamp,
                    'snapshot' => $this->snapshot($poll),
                ];
                $request->session()->put('poll_forms', array_slice($forms, -20, null, true));
            }

            return [
                'poll' => $poll,
                'link' => $link,
                'token' => $token,
                'snapshot' => $forms[$token]['snapshot'],
            ];
        });
    }

    public function submit(SubmissionRequest $request, string $code, string $browser): string
    {
        return $this->withLockedLink($code, function (ShortLink $link, Poll $poll) use ($request, $browser) {
            $token = $request->input('form_token');
            $formHash = is_string($token) && strlen($token) === 64 ? hash('sha256', $token) : null;
            if ($formHash && PollResponse::where([
                'short_link_id' => $link->id, 'form_hash' => $formHash, 'browser_hash' => $browser,
            ])->exists()) {
                return 'thanks';
            }

            if ($this->gate($link, $poll, $browser)) {
                return 'done';
            }

            $forms = $request->session()->get('poll_forms', []);
            $form = $formHash ? ($forms[$token] ?? null) : null;
            if ($form === null || $form['link'] !== $link->id || $form['browser'] !== $browser) {
                throw ValidationException::withMessages(['form_token' => 'Откройте форму опроса заново.']);
            }

            $poll->load('questions.options');
            $validated = $request->validateAnswers($poll);
            $duration = max(0, now()->timestamp - $form['issued_at']);
            $this->store($poll, $link, $validated, $form['snapshot'], [
                'browser_hash' => $browser,
                'form_hash' => $formHash,
                'ip' => $request->ip() ?? '0.0.0.0',
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 4096),
                'submitted_at' => now(),
                'duration_seconds' => $duration,
                'suspicious' => $duration < self::SECONDS_PER_QUESTION * $poll->questions->count(),
            ]);

            return 'thanks';
        });
    }

    public function store(Poll $poll, ShortLink $link, array $values, array $snapshot, array $metadata): PollResponse
    {
        $response = $poll->responses()->create($metadata + ['short_link_id' => $link->id]);
        foreach ($poll->questions as $question) {
            $value = $values[$question->id] ?? null;
            $labels = $snapshot[$question->id];
            $answer = $response->answers()->create([
                'question_id' => $question->id,
                'question_text' => $labels['text'],
                'position' => $labels['position'],
                'answered' => $value !== null,
                'text_value' => $question->type === 'text' ? $value : null,
                'scale_value' => $question->type === 'scale' ? $value : null,
            ]);
            if ($value !== null && in_array($question->type, ['single', 'multiple'], true)) {
                $choices = [];
                foreach ((array) $value as $choice) {
                    $choices[$choice] = [
                        'option_text' => $labels['options'][$choice]['text'],
                        'position' => $labels['options'][$choice]['position'],
                    ];
                }
                $answer->choices()->attach($choices);
            }
        }

        $link->increment('responses_count');
        $poll->increment('responses_count');

        return $response;
    }

    public function snapshot(Poll $poll): array
    {
        return $poll->questions->mapWithKeys(fn ($question) => [
            $question->id => [
                'text' => $question->text,
                'position' => $question->position,
                'options' => $question->options->mapWithKeys(fn ($option) => [
                    $option->id => $option->only(['text', 'position']),
                ])->all(),
            ],
        ])->all();
    }

    private function withLockedLink(string $code, callable $action): mixed
    {
        $candidate = ShortLink::withTrashed()->where('code', $code)->firstOrFail();

        return DB::transaction(function () use ($candidate, $action) {
            // Poll first, link second, matching the lock order used by admin mutations.
            $poll = Poll::withTrashed()->lockForUpdate()->findOrFail($candidate->poll_id);
            $link = ShortLink::withTrashed()->lockForUpdate()->findOrFail($candidate->id);

            return $action($link, $poll);
        }, 3);
    }

    private function gate(ShortLink $link, Poll $poll, string $browser): ?string
    {
        $now = now();
        abort_if($poll->status === 'draft', 404);
        abort_if($link->trashed() || $poll->trashed(), 410, 'Опрос больше не доступен');
        abort_if(! $link->active || $link->expires_at?->lte($now), 403, 'Ссылка недействительна');

        if ($poll->status === 'closed' || $poll->starts_at?->gt($now) || $poll->ends_at?->lte($now)) {
            $label = 'Опрос не проводится';
            if ($poll->starts_at?->gt($now)) {
                $label .= '. Начало '.PollTime::show($poll->starts_at);
            }
            abort(403, $label);
        }

        abort_if($link->submission_limit !== null && $link->responses_count >= $link->submission_limit, 403, 'Лимит прохождений исчерпан');
        if (PollResponse::where(['short_link_id' => $link->id, 'browser_hash' => $browser])->exists()) {
            return 'Вы уже прошли этот опрос';
        }

        return null;
    }
}
