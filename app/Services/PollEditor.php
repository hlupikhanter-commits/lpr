<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\Question;
use App\Support\PollTime;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PollEditor
{
    public function save(array $data, ?Poll $poll): Poll
    {
        return DB::transaction(function () use ($data, $poll) {
            $questions = $data['questions'];
            $attributes = Arr::except($data, 'questions');
            foreach (['starts_at', 'ends_at'] as $field) {
                $attributes[$field] = PollTime::local($data[$field] ?? null);
            }

            if ($poll === null) {
                $poll = Poll::create($attributes);
            } else {
                $poll = Poll::lockForUpdate()->findOrFail($poll->id);
                $poll->load('questions.options');
                $this->assertEditable($poll, $attributes, $questions);
                $poll->update($attributes);
            }
            $this->syncQuestions($poll, $questions);

            return $poll;
        }, 3);
    }

    private function assertEditable(Poll $poll, array $attributes, array $questions): void
    {
        if ($poll->status === 'draft' && ! $poll->responses_count) {
            return;
        }
        $hasResponses = $poll->responses_count > 0;
        if ($hasResponses && (int) $attributes['category_id'] !== (int) $poll->category_id) {
            $this->reject('category_id', 'После получения ответов категорию изменить нельзя.');
        }
        $existing = $poll->questions->keyBy('id');

        if (count($questions) !== $existing->count()) {
            $this->reject('questions', 'В этом опросе нельзя добавлять или удалять вопросы.');
        }
        foreach ($questions as $position => $input) {
            $path = "questions.$position";
            $question = $existing->get($input['id'] ?? 0);
            if (! $question || ($hasResponses && $question->position !== $position + 1)) {
                $this->reject("$path.text", 'Нельзя заменить вопрос или изменить его порядок после получения ответов.');
            }

            $expected = $this->questionFields($input, $position + 1);
            foreach (['type', 'required', 'min_choices', 'max_choices', 'scale_max'] as $field) {
                if ($question->{$field} !== $expected[$field]) {
                    $this->reject("$path.$field", 'Этот параметр можно менять только в черновике.');
                }
            }
            $options = $input['options'] ?? [];
            if (count($options) !== $question->options->count()) {
                $this->reject("$path.options", 'Нельзя добавлять или удалять варианты.');
            }
            foreach ($options as $i => $option) {
                if ((int) ($option['id'] ?? 0) !== $question->options[$i]->id) {
                    $this->reject("$path.options.$i.text", 'Разрешено менять только текст варианта.');
                }
            }
        }
    }

    public function syncQuestions(Poll $poll, array $questions): void
    {
        $existing = $poll->loadMissing('questions.options')->questions->keyBy('id');
        $kept = [];

        foreach (array_values($questions) as $index => $input) {
            $path = "questions.$index";
            $fields = $this->questionFields($input, $index + 1);
            if (isset($input['id'])) {
                $question = $existing->get($input['id']);
                if (! $question) {
                    $this->reject("$path.text", 'Вопрос не принадлежит опросу.');
                }
                $question->update($fields);
            } else {
                $question = $poll->questions()->create($fields);
            }
            $kept[] = $question->id;
            $this->syncOptions($question, $input['options'] ?? [], $path);
        }

        foreach ($existing->except($kept) as $question) {
            foreach ($question->options as $option) {
                $option->delete();
            }
            $question->delete();
        }
        $poll->unsetRelation('questions');
    }

    private function syncOptions(Question $question, array $inputs, string $path): void
    {
        $existing = $question->options->keyBy('id');
        $kept = [];
        foreach (array_values($inputs) as $index => $input) {
            $fields = ['text' => $input['text'], 'position' => $index + 1];
            if (isset($input['id'])) {
                $option = $existing->get($input['id']);
                if (! $option) {
                    $this->reject("$path.options.$index.text", 'Вариант не принадлежит вопросу.');
                }
                $option->update($fields);
            } else {
                $option = $question->options()->create($fields);
            }
            $kept[] = $option->id;
        }

        foreach ($existing->except($kept) as $option) {
            $option->delete();
        }
    }

    private function questionFields(array $input, int $position): array
    {
        return [
            'type' => $input['type'],
            'text' => $input['text'],
            'required' => (bool) ($input['required'] ?? true),
            'position' => $position,
            'min_choices' => $input['type'] === 'multiple' ? (int) $input['min_choices'] : null,
            'max_choices' => $input['type'] === 'multiple' ? (int) $input['max_choices'] : null,
            'scale_max' => $input['type'] === 'scale' ? (int) $input['scale_max'] : null,
        ];
    }

    public function transition(Poll $poll, string $to): void
    {
        DB::transaction(function () use ($poll, $to) {
            $poll = Poll::lockForUpdate()->findOrFail($poll->id);
            $from = $poll->status;
            $valid = match ($to) {
                'published' => $from === 'draft' ||
                    ($from === 'closed' && ($poll->ends_at === null || $poll->ends_at->isFuture())),
                'closed' => $from === 'published',
                default => false,
            };
            if (! $valid) {
                $this->reject('status', 'Этот переход статуса недоступен.');
            }
            if ($to === 'published') {
                $poll->load('questions.options');
                if ($poll->questions->isEmpty() || ! $poll->questions->every($this->validQuestion(...))) {
                    $this->reject('status', 'Перед публикацией добавьте и проверьте вопросы.');
                }
            }
            $poll->update(['status' => $to]);
        }, 3);
    }

    private function validQuestion(Question $question): bool
    {
        $count = $question->options->count();
        $labels = $question->options->map(fn ($option) => mb_strtolower(trim($option->text)));
        $validOptions = $count >= 2 && $count <= 6 && $labels->unique()->count() === $count &&
            $labels->every(fn ($text) => $text !== '' && mb_strlen($text) <= 128);

        return mb_strlen(trim($question->text)) >= 3 && match ($question->type) {
            'single' => $validOptions,
            'multiple' => $validOptions && $question->min_choices >= 1 &&
                $question->min_choices <= $question->max_choices && $question->max_choices <= $count,
            'scale' => $count === 0 && in_array($question->scale_max, [5, 10], true),
            'text' => $count === 0,
            default => false,
        };
    }

    public function copy(Poll $source): Poll
    {
        return Cache::lock('poll-copy', 30)->block(10, fn () => DB::transaction(function () use ($source) {
            $source = Poll::lockForUpdate()->with('questions.options')->findOrFail($source->id);
            for ($number = 1; ; $number++) {
                $suffix = $number === 1 ? ' (копия)' : " (копия $number)";
                $title = mb_substr($source->title, 0, 255 - mb_strlen($suffix)).$suffix;
                if (! Poll::withTrashed()->where('title', $title)->exists()) {
                    break;
                }
            }
            $copy = Poll::create($source->only(['category_id', 'description', 'starts_at', 'ends_at']) + ['title' => $title]);
            foreach ($source->questions as $question) {
                $new = $copy->questions()->create(Arr::only($question->getAttributes(), $question->getFillable()));
                foreach ($question->options as $option) {
                    $new->options()->create($option->only(['text', 'position']));
                }
            }

            return $copy;
        }, 3));
    }

    private function reject(string $path, string $message): never
    {
        throw ValidationException::withMessages([$path => $message]);
    }
}
