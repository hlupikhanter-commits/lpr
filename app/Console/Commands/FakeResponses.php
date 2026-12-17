<?php

namespace App\Console\Commands;

use App\Models\Poll;
use App\Models\ShortLink;
use App\Services\Participation;
use App\Services\ShortLinks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FakeResponses extends Command
{
    protected $signature = 'polls:fake-responses {poll} {count}';

    protected $description = 'Добавить случайные прохождения для проверки экспорта и статистики';

    public function handle(ShortLinks $links): int
    {
        $pollId = filter_var($this->argument('poll'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $count = filter_var($this->argument('count'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $poll = $pollId ? Poll::find($pollId) : null;
        if (! $poll || ! $count || ! $poll->questions()->exists()) {
            $this->error('Укажите ID существующего опроса с вопросами и положительное число прохождений.');

            return self::FAILURE;
        }

        $link = $links->create($poll, ['title' => 'Тестовые прохождения']);
        for ($remaining = $count; $remaining > 0; $remaining -= $batch) {
            $batch = min(200, $remaining);
            $this->generate($poll, $link, $batch);
        }

        $this->info("Добавлено прохождений: {$count}. Код ссылки: {$link->code}.");

        return self::SUCCESS;
    }

    private function generate(Poll $poll, ShortLink $link, int $batch): void
    {
        DB::transaction(function () use ($poll, $link, $batch) {
            $poll = Poll::lockForUpdate()->with('questions.options')->findOrFail($poll->id);
            $link = $poll->links()->lockForUpdate()->findOrFail($link->id);
            $responses = [];

            for ($i = 0; $i < $batch; $i++) {
                $duration = random_int(3, 40) * $poll->questions->count();
                $responses[] = [
                    'poll_id' => $poll->id,
                    'short_link_id' => $link->id,
                    'browser_hash' => bin2hex(random_bytes(32)),
                    'form_hash' => bin2hex(random_bytes(32)),
                    'ip' => '192.0.2.'.random_int(1, 254),
                    'user_agent' => 'Admin Polls test data',
                    'submitted_at' => now()->subMinutes(random_int(0, 1440)),
                    'duration_seconds' => $duration,
                    'suspicious' => $duration < Participation::SECONDS_PER_QUESTION * $poll->questions->count(),
                    'excluded' => false,
                ];
            }
            DB::table('poll_responses')->insert($responses);
            $responseIds = DB::table('poll_responses')->whereIn('form_hash', array_column($responses, 'form_hash'))->pluck('id');

            $answers = $selected = [];
            foreach ($responseIds as $responseId) {
                foreach ($poll->questions as $question) {
                    $answered = $question->required || random_int(1, 5) !== 1;
                    $answers[] = [
                        'poll_response_id' => $responseId,
                        'question_id' => $question->id,
                        'question_text' => $question->text,
                        'position' => $question->position,
                        'answered' => $answered,
                        'scale_value' => $answered && $question->type === 'scale' ? random_int(1, $question->scale_max) : null,
                        'text_value' => $answered && $question->type === 'text' ? 'Тестовый ответ '.random_int(1, 5000) : null,
                    ];
                    if ($answered && in_array($question->type, ['single', 'multiple'], true)) {
                        $count = $question->type === 'single' ? 1 : random_int($question->min_choices, $question->max_choices);
                        $selected[$responseId][$question->id] = $question->options->shuffle()->take($count);
                    }
                }
            }
            foreach (array_chunk($answers, 1000) as $rows) {
                DB::table('answers')->insert($rows);
            }

            $choices = [];
            $saved = DB::table('answers')->whereIn('poll_response_id', $responseIds)
                ->get(['id', 'poll_response_id', 'question_id']);
            foreach ($saved as $answer) {
                foreach ($selected[$answer->poll_response_id][$answer->question_id] ?? [] as $option) {
                    $choices[] = [
                        'answer_id' => $answer->id,
                        'poll_option_id' => $option->id,
                        'option_text' => $option->text,
                        'position' => $option->position,
                    ];
                }
            }
            foreach (array_chunk($choices, 1000) as $rows) {
                DB::table('answer_choices')->insert($rows);
            }

            $link->increment('responses_count', $batch);
            $link->increment('visits_count', $batch);
            $poll->increment('responses_count', $batch);
        }, 3);
    }
}
