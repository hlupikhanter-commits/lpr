<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\ShortLink;
use App\Support\PollTime;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShortLinks
{
    public const PATTERN = '[A-Za-z0-9_-]{11}';

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_-';

    public static function publicUrl(ShortLink $link): string
    {
        $origin = config('app.poll_origin') ?: request()->getSchemeAndHttpHost();

        return rtrim($origin, '/').route('public.poll', $link->code, false);
    }

    public static function availability(Poll $poll): ?string
    {
        return match (true) {
            $poll->status === 'draft' => 'Сейчас это черновик. Опубликуйте опрос, чтобы участники смогли открыть ссылку.',
            $poll->ends_at?->lte(now()) => 'Период завершён. Измените дату окончания в настройках опроса.',
            $poll->status === 'closed' => 'Опрос закрыт. Опубликуйте его снова для приёма ответов.',
            $poll->starts_at?->isFuture() => 'Опрос откроется '.PollTime::show($poll->starts_at).' по Калининграду.',
            default => null,
        };
    }

    public function create(Poll $poll, array $data): ShortLink
    {
        $data['expires_at'] = PollTime::local($data['expires_at'] ?? null);

        return DB::transaction(function () use ($poll, $data) {
            $poll = Poll::lockForUpdate()->findOrFail($poll->id);
            for ($attempt = 0; $attempt < 5; $attempt++) {
                try {
                    return $poll->links()->create($data + ['code' => $this->code()]);
                } catch (UniqueConstraintViolationException) {
                    // A code is reserved permanently by the database unique index.
                }
            }

            throw ValidationException::withMessages(['title' => 'Не удалось подобрать уникальный код. Повторите попытку.']);
        }, 3);
    }

    private function code(): string
    {
        $code = '';
        for ($i = 0; $i < 11; $i++) {
            $code .= self::ALPHABET[random_int(0, 63)];
        }

        return $code;
    }

    public static function status(ShortLink $link): string
    {
        return match (true) {
            ! $link->active => 'неактивна',
            $link->expires_at?->lte(now()) ?? false => 'истёк срок',
            $link->submission_limit !== null && $link->responses_count >= $link->submission_limit => 'лимит исчерпан',
            default => 'активна',
        };
    }
}
