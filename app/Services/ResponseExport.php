<?php

namespace App\Services;

use App\Models\Answer;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Support\PollTime;
use App\Support\ResponseFilters;

class ResponseExport
{
    public static function value(Answer $answer): string
    {
        if (! $answer->answered) {
            return '';
        }

        return $answer->text_value ?? $answer->scale_value ??
            $answer->choices->map(fn ($choice) => $choice->pivot->option_text)->implode(' | ');
    }

    public function download(Poll $poll, array $filters)
    {
        $questions = $poll->questions()->get(['id', 'text']);
        $query = ResponseFilters::apply($poll->responses()->getQuery(), $filters)
            ->with(['link', 'answers.choices']);

        return response()->streamDownload(function () use ($questions, $query) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            $fields = ['ID', 'Ссылка', 'Код', 'IP', 'User-Agent', 'Дата и время', 'Длительность', 'Подозрительное', 'Исключено'];
            $this->row($out, [...$fields, ...$questions->pluck('text')->all()]);

            foreach ($query->lazyById(200) as $response) {
                $answers = $response->answers->keyBy('question_id');
                $name = $response->link->title.($response->link->trashed() ? ' (удалена)' : '');
                $cells = $questions->map(function ($question) use ($answers) {
                    $answer = $answers->get($question->id);
                    if ($answer === null) {
                        return '';
                    }
                    $value = self::value($answer);
                    if ($answer->question_text !== $question->text) {
                        return $answer->question_text."\n".$value;
                    }

                    return $value;
                });

                $this->row($out, [
                    $response->id, $name, $response->link->code, $response->ip, $response->user_agent,
                    PollTime::show($response->submitted_at), self::duration($response),
                    $response->suspicious ? 'Да' : 'Нет', $response->excluded ? 'Да' : 'Нет', ...$cells->all(),
                ]);
            }
            fclose($out);
        }, "poll-{$poll->id}-responses.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public static function duration(PollResponse $response): string
    {
        return sprintf('%02d:%02d', intdiv($response->duration_seconds, 60), $response->duration_seconds % 60);
    }

    private function row($stream, array $fields): void
    {
        $fields = array_map(static function ($value) {
            if (is_string($value) && preg_match('/^(?:[\t\r\n]|[\s\x{FEFF}]*[=+@-])/u', $value)) {
                return "'".$value;
            }

            return $value;
        }, $fields);

        fputcsv($stream, $fields, ';', '"', '');
    }
}
