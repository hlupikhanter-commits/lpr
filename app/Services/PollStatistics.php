<?php

namespace App\Services;

use App\Models\Poll;
use App\Support\ResponseFilters;
use Illuminate\Support\Facades\DB;

class PollStatistics
{
    public function calculate(Poll $poll, array $filters): array
    {
        return DB::transaction(fn () => $this->snapshot($poll, $filters));
    }

    private function snapshot(Poll $poll, array $filters): array
    {
        $responses = ResponseFilters::apply($poll->responses()->getQuery()->where('excluded', false), $filters);
        if (isset($filters['question_id'], $filters['option_id'])) {
            $responses->whereExists(function ($query) use ($filters) {
                $query->selectRaw('1')->from('answers as segment_answer')
                    ->join('answer_choices as segment_choice', 'segment_choice.answer_id', '=', 'segment_answer.id')
                    ->whereColumn('segment_answer.poll_response_id', 'poll_responses.id')
                    ->where('segment_answer.question_id', $filters['question_id'])
                    ->where('segment_choice.poll_option_id', $filters['option_id']);
            });
        }

        $total = (clone $responses)->count();
        $ids = (clone $responses)->select('poll_responses.id');
        $answers = DB::table('answers')->joinSub($ids, 'filtered', 'filtered.id', '=', 'answers.poll_response_id')
            ->where('answers.answered', true);
        $counts = (clone $answers)->selectRaw('question_id, COUNT(*) AS total')->groupBy('question_id')
            ->pluck('total', 'question_id');
        $choices = (clone $answers)->join('answer_choices', 'answer_choices.answer_id', '=', 'answers.id')
            ->selectRaw('poll_option_id, COUNT(*) AS total')->groupBy('poll_option_id')->pluck('total', 'poll_option_id');
        $scales = (clone $answers)->whereNotNull('scale_value')
            ->selectRaw('question_id, scale_value, COUNT(*) AS total')->groupBy('question_id', 'scale_value')
            ->orderBy('scale_value')->get()->groupBy('question_id');
        $rankedTexts = (clone $answers)->join('poll_responses', 'poll_responses.id', '=', 'answers.poll_response_id')
            ->whereNotNull('text_value')->select('question_id', 'text_value')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY question_id ORDER BY poll_responses.submitted_at DESC, answers.id DESC) AS answer_rank');
        $texts = DB::query()->fromSub($rankedTexts, 'ranked')->where('answer_rank', '<=', 10)
            ->orderBy('answer_rank')->get()->groupBy('question_id');

        $poll->loadMissing('questions.options');
        $questions = [];
        foreach ($poll->questions as $question) {
            $answered = (int) ($counts[$question->id] ?? 0);
            $item = $question->only(['id', 'type', 'text']) + ['answered' => $answered];
            if (! $question->required) {
                $item['skipped'] = $total - $answered;
            }

            if (in_array($question->type, ['single', 'multiple'], true)) {
                $optionCounts = $question->options->map(fn ($option) => (int) ($choices[$option->id] ?? 0))->all();
                $percents = $question->type === 'single'
                    ? $this->share($optionCounts, $answered)
                    : array_map(fn ($count) => $answered ? round(100 * $count / $answered, 1) : 0, $optionCounts);
                $item['options'] = $question->options->map(fn ($option, $index) => $option->only(['id', 'text']) + [
                    'count' => $optionCounts[$index],
                    'percent' => $percents[$index],
                ])->all();
            } elseif ($question->type === 'scale') {
                $distribution = array_fill_keys(range(1, $question->scale_max), 0);
                foreach ($scales->get($question->id, []) as $bucket) {
                    $distribution[$bucket->scale_value] = (int) $bucket->total;
                }
                $item += $this->scale($distribution, $answered);
            } else {
                $item['latest'] = $texts->get($question->id, collect())->pluck('text_value')->all();
            }
            $questions[] = $item;
        }

        return [
            'poll' => $poll->only(['id', 'title', 'status']) + ['responses_count' => $total],
            'questions' => $questions,
        ];
    }

    private function share(array $counts, int $total): array
    {
        if ($total === 0) {
            return array_fill_keys(array_keys($counts), 0);
        }

        $whole = $remainders = [];
        foreach ($counts as $position => $count) {
            $whole[$position] = intdiv($count * 100, $total);
            $remainders[$position] = $count * 100 % $total;
        }

        $order = array_keys($counts);
        usort($order, fn (int $a, int $b) => ($remainders[$b] <=> $remainders[$a]) ?: ($a <=> $b));
        $missing = 100 - array_sum($whole);
        foreach (array_slice($order, 0, $missing) as $position) {
            $whole[$position]++;
        }

        return $whole;
    }

    private function scale(array $distribution, int $total): array
    {
        $result = ['average' => null, 'median' => null, 'distribution' => (object) $distribution];
        if ($total === 0) {
            return $result;
        }

        $sum = $seen = 0;
        $left = $right = null;
        foreach ($distribution as $value => $count) {
            $seen += $count;
            $sum += $value * $count;
            if ($seen >= intdiv($total + 1, 2)) {
                $left ??= $value;
            }
            if ($seen >= intdiv($total, 2) + 1) {
                $right ??= $value;
            }
        }
        $result['average'] = round($sum / $total, 2);
        $result['median'] = ($left + $right) / 2;

        return $result;
    }
}
