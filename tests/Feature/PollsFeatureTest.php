<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AuditEntry;
use App\Models\Category;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Models\ShortLink;
use App\Models\User;
use App\Services\Participation;
use App\Services\PollStatistics;
use App\Services\ShortLinks;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class PollsFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $database = config('database.connections.mysql.database');
        if (config('database.default') !== 'mysql' || ! str_ends_with((string) $database, '_test') ||
            config('database.connections.mysql.url')) {
            throw new \RuntimeException('Feature-тестам требуется отдельная база MySQL с суффиксом _test.');
        }
    }

    private function user(string $role = 'admin'): User
    {
        return User::forceCreate([
            'name' => ucfirst($role), 'login' => $role, 'role' => $role,
            'email' => "$role@example.test", 'password' => Hash::make('secr3t'),
        ]);
    }

    private function poll(string $status = 'published'): Poll
    {
        $category = Category::create(['title' => 'Спорт', 'normalized_title' => 'спорт']);
        $poll = Poll::create([
            'title' => 'Выбор секции', 'description' => 'Выберите подходящую секцию.',
            'category_id' => $category->id, 'status' => $status,
        ]);
        $question = $poll->questions()->create(['type' => 'single', 'text' => 'Любимый спорт?', 'required' => true, 'position' => 1]);
        foreach (['Футбол', 'Волейбол', 'Теннис'] as $position => $text) {
            $question->options()->create(['text' => $text, 'position' => $position + 1]);
        }

        return $poll->load('questions.options');
    }

    private function link(Poll $poll, array $data = []): ShortLink
    {
        return app(ShortLinks::class)->create($poll, $data + ['title' => 'Основная']);
    }

    private function pollData(Poll $poll): array
    {
        return $poll->only(['title', 'description', 'category_id']) + [
            'questions' => $poll->questions->map(fn ($question) => $question->only(['id', 'type', 'text', 'required']) +
                ['options' => $question->options->map->only(['id', 'text'])->all()]
            )->all(),
        ];
    }

    private function open(ShortLink $link): TestResponse
    {
        return $this->get(route('public.poll', $link->code))->assertOk()->assertSee('Завершить опрос');
    }

    private function formToken(TestResponse $response): string
    {
        preg_match('/name="form_token" value="([a-f0-9]{64})"/', $response->getContent(), $matches);
        $this->assertNotEmpty($matches, 'Токен формы не отобразился.');

        return $matches[1];
    }

    private function browser(TestResponse $response): void
    {
        $cookie = collect($response->headers->getCookies())->first(fn (Cookie $cookie) => $cookie->getName() === Participation::COOKIE);
        $this->assertNotNull($cookie);
        $this->withUnencryptedCookie(Participation::COOKIE, $cookie->getValue());
    }

    private function sample(Poll $poll, ShortLink $link, array $values, array $meta = []): PollResponse
    {
        return DB::transaction(function () use ($poll, $link, $values, $meta) {
            $poll = $poll->fresh(['questions.options']);
            $link = $link->fresh();
            $service = app(Participation::class);

            return $service->store($poll, $link, $values, $service->snapshot($poll), $meta + [
                'browser_hash' => bin2hex(random_bytes(32)), 'form_hash' => bin2hex(random_bytes(32)),
                'ip' => '192.0.2.12', 'user_agent' => 'Test agent', 'submitted_at' => now(),
                'duration_seconds' => 10, 'suspicious' => false,
            ]);
        });
    }

    public function test_guest_is_sent_to_admin_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/audit')->assertRedirect('/admin/login');
    }

    public function test_analyst_can_read_but_cannot_mutate(): void
    {
        $poll = $this->poll();
        $link = $this->link($poll);
        $this->actingAs($this->user('analyst'))->get('/admin/polls')->assertOk()->assertSee($poll->title);
        $this->post('/admin/polls', [])->assertForbidden();
        $this->put("/admin/polls/$poll->id", [])->assertForbidden();
        $this->post("/admin/polls/$poll->id/links/$link->id/toggle")->assertForbidden();
        $this->delete("/admin/polls/$poll->id")->assertForbidden();
        $this->post("/admin/polls/$poll->id/links", [])->assertForbidden();
        $this->post('/admin/api-tokens', [])->assertForbidden();
        $this->delete("/admin/categories/$poll->category_id")->assertForbidden();
        $this->assertFalse($poll->fresh()->trashed());
    }

    public function test_fifth_failure_blocks_valid_password_for_sixty_seconds(): void
    {
        $this->user();
        $this->freezeTime();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['login' => 'admin', 'password' => 'wrong'])
                ->assertSessionHasErrors('login');
        }
        $this->post('/admin/login', ['login' => 'admin', 'password' => 'secr3t'])
            ->assertSessionHasErrors(['login' => 'Вход заблокирован. Повторите попытку через 60 с.']);
        $this->assertGuest();
        $this->travel(61)->seconds();
        $this->post('/admin/login', ['login' => 'admin', 'password' => 'secr3t'])->assertRedirect('/admin/polls');
        $this->assertAuthenticated();
    }

    public function test_logout_invalidates_session_and_only_accepts_post(): void
    {
        $this->user();
        $this->post('/admin/login', ['login' => 'admin', 'password' => 'secr3t'])->assertRedirect('/admin/polls');
        $this->get('/admin/logout')->assertMethodNotAllowed();
        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_category_normalizes_case_and_whitespace(): void
    {
        $this->actingAs($this->user());
        $this->post('/admin/categories', ['title' => 'Спорт'])->assertSessionHas('notice');
        $this->post('/admin/categories', ['title' => ' спорт '])->assertSessionHasErrors('normalized_title');
        $this->assertDatabaseCount('categories', 1);
    }

    public function test_category_cannot_be_deleted_with_soft_deleted_polls(): void
    {
        $poll = $this->poll();
        $this->actingAs($this->user())
            ->delete("/admin/categories/$poll->category_id")->assertSessionHas('error');
        $poll->delete();
        $this->delete("/admin/categories/$poll->category_id")->assertSessionHas('error');
        $this->assertDatabaseHas('categories', ['id' => $poll->category_id]);
        $this->expectException(QueryException::class);
        DB::table('categories')->where('id', $poll->category_id)->delete();
    }

    public function test_invalid_nested_insert_rolls_back_entire_poll(): void
    {
        $source = $this->poll('draft');
        $input = $this->pollData($source);
        $input['questions'] = [
            ['type' => 'text', 'text' => 'Первый вопрос'],
            ['type' => 'single', 'text' => 'Второй вопрос', 'options' => [
                ['id' => $source->questions[0]->options[0]->id, 'text' => 'Чужой вариант'],
                ['text' => 'Другой вариант'],
            ]],
        ];
        $this->actingAs($this->user())->postJson('/admin/polls', $input)
            ->assertUnprocessable()->assertJsonValidationErrors('questions.1.options.0.text');
        $this->assertDatabaseCount('polls', 1);
        $this->assertDatabaseCount('questions', 1);
        $this->assertDatabaseCount('poll_options', 3);
        $this->assertDatabaseCount('audit_entries', 0);
    }

    public function test_add_question_on_published_poll_is_rejected(): void
    {
        $poll = $this->poll();
        $input = $this->pollData($poll);
        $input['questions'][] = ['type' => 'text', 'text' => 'Новый вопрос'];
        $this->actingAs($this->user())->putJson("/admin/polls/$poll->id", $input)
            ->assertUnprocessable()->assertJsonValidationErrors('questions');
        $this->assertDatabaseCount('questions', 1);
    }

    public function test_new_poll_ignores_client_status_and_dynamically_submitted_questions_save(): void
    {
        $poll = $this->poll();
        $this->actingAs($this->user())->post('/admin/polls', [
            'title' => 'Новый опрос', 'description' => 'Описание', 'category_id' => $poll->category_id,
            'status' => 'published', 'definition' => json_encode([
                ['type' => 'scale', 'text' => 'Оцените работу', 'scale_max' => 5, 'required' => true],
                ['type' => 'multiple', 'text' => 'Ваши интересы', 'min_choices' => 1, 'max_choices' => 2, 'options' => [
                    ['text' => 'Кино'], ['text' => 'Музыка'],
                ]],
            ]),
        ])->assertSessionHas('notice')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('polls', ['title' => 'Новый опрос', 'status' => 'draft']);
        $this->assertDatabaseHas('questions', ['type' => 'scale', 'scale_max' => 5]);
        $this->assertDatabaseHas('questions', ['type' => 'multiple', 'required' => 1]);
    }

    public function test_poll_copy_keeps_questions_only_and_increments_suffix(): void
    {
        $poll = $this->poll();
        $this->link($poll);
        $this->actingAs($this->user());
        $this->post("/admin/polls/$poll->id/copy")->assertSessionHas('notice');
        $this->post("/admin/polls/$poll->id/copy")->assertSessionHas('notice');
        $copy = Poll::where('title', $poll->title.' (копия 2)')->firstOrFail();
        $this->assertSame('draft', $copy->status);
        $this->assertSame(['Футбол', 'Волейбол', 'Теннис'], $copy->questions()->first()->options()->pluck('text')->all());
        $this->assertSame(0, $copy->links()->count());
    }

    public function test_variant_code_is_eleven_case_sensitive_characters(): void
    {
        $poll = $this->poll();
        $link = $this->link($poll);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{11}$/D', $link->code);
        $link->update(['code' => 'Ab1_23-xY90']);
        $this->get('/ab1_23-xY90')->assertNotFound();
        $this->open($link)->assertSee($poll->title);
    }

    public function test_unknown_code_and_draft_take_precedence(): void
    {
        $link = $this->link($this->poll('draft'));
        $link->delete();
        $this->get('/AbcD-efG_12')->assertNotFound()->assertSee('Страница не найдена');
        $this->get('/'.$link->code)->assertNotFound()->assertSee('Страница не найдена');
    }

    public function test_deleted_link_takes_precedence_over_inactive(): void
    {
        $link = $this->link($this->poll());
        $link->update(['active' => false]);
        $link->delete();
        $this->get('/'.$link->code)->assertGone()->assertSee('Опрос больше не доступен');
    }

    public function test_deleted_poll_returns_gone(): void
    {
        $poll = $this->poll();
        $link = $this->link($poll);
        $poll->delete();
        $this->get('/'.$link->code)->assertGone()->assertSee('Опрос больше не доступен');
    }

    public function test_inactive_and_expired_links_precede_closed_poll(): void
    {
        $poll = $this->poll('closed');
        $inactive = $this->link($poll);
        $inactive->update(['active' => false]);
        $expired = $this->link($poll);
        $expired->update(['expires_at' => now()->subMinute()]);
        foreach ([$inactive, $expired] as $link) {
            $this->get('/'.$link->code)->assertForbidden()->assertSee('Ссылка недействительна');
        }
    }

    public function test_closed_or_future_poll_precedes_exhausted_link(): void
    {
        $poll = $this->poll('closed');
        $link = $this->link($poll, ['submission_limit' => 1]);
        $link->increment('responses_count');
        $this->get('/'.$link->code)->assertForbidden()->assertSee('Опрос не проводится');
        $poll->update(['status' => 'published', 'starts_at' => '2099-01-01 00:00:00']);
        $this->get('/'.$link->code)->assertForbidden()->assertSee('01.01.2099 02:00:00');
    }

    public function test_open_counts_a_browser_once_per_half_hour(): void
    {
        $this->freezeTime();
        $link = $this->link($this->poll());
        $this->browser($this->open($link));
        $this->open($link);
        $this->assertEquals(1, $link->fresh()->visits_count);
        $this->travel(30)->minutes();
        $this->open($link);
        $this->assertEquals(2, $link->fresh()->visits_count);
    }

    public function test_unrelated_answer_option_and_unknown_question_are_rejected(): void
    {
        $poll = $this->poll();
        $choice = $poll->questions[0]->options[0];
        $link = $this->link($poll);
        $open = $this->open($link);
        $this->browser($open);
        $token = $this->formToken($open);
        $this->postJson('/'.$link->code, ['form_token' => $token, 'answers' => [99999 => $choice->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('answers');
        $another = $poll->questions()->create(['type' => 'single', 'text' => 'Другой вопрос', 'required' => false, 'position' => 2]);
        $option = $another->options()->create(['text' => 'Другое', 'position' => 1]);
        $this->postJson('/'.$link->code, ['form_token' => $token, 'answers' => [$choice->question_id => $option->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('answers.'.$choice->question_id);
        $this->assertDatabaseCount('poll_responses', 0);
    }

    public function test_submission_is_idempotent_and_browser_is_recognized(): void
    {
        $this->freezeTime();
        $poll = $this->poll();
        $choice = $poll->questions[0]->options[0];
        $link = $this->link($poll);
        $open = $this->open($link);
        $this->browser($open);
        $data = ['form_token' => $this->formToken($open), 'answers' => [$choice->question_id => $choice->id]];
        $thanks = '/'.$link->code.'/thanks';
        $this->post('/'.$link->code, $data)->assertRedirect($thanks);
        $this->get($thanks)->assertOk()->assertSee('Спасибо за прохождение опроса');
        $this->post('/'.$link->code, $data)->assertRedirect($thanks);
        $this->get('/'.$link->code)->assertOk()->assertSee('Вы уже прошли этот опрос');
        $this->assertDatabaseCount('poll_responses', 1);
        $this->assertDatabaseHas('poll_responses', ['duration_seconds' => 0, 'suspicious' => 1]);
    }

    public function test_limit_precedes_browser_check_and_blocks_fresh_submissions(): void
    {
        $poll = $this->poll();
        $choice = $poll->questions[0]->options[0];
        $link = $this->link($poll, ['submission_limit' => 1]);
        $open = $this->open($link);
        $this->browser($open);
        $data = ['form_token' => $this->formToken($open), 'answers' => [$choice->question_id => $choice->id]];
        $this->sample($poll, $link, $data['answers']);
        $this->post('/'.$link->code, $data)->assertForbidden()->assertSee('Лимит прохождений исчерпан');
        $this->get('/'.$link->code)->assertForbidden()->assertSee('Лимит прохождений исчерпан');
        $this->assertDatabaseCount('poll_responses', 1);
    }

    public function test_largest_remainder_prioritizes_first_option_in_tie(): void
    {
        $poll = $this->poll();
        $link = $this->link($poll);
        $question = $poll->questions[0];
        foreach ($question->options as $option) {
            $this->sample($poll, $link, [$question->id => $option->id]);
        }
        $stats = app(PollStatistics::class)->calculate($poll, []);
        $this->assertSame([34, 33, 33], array_column($stats['questions'][0]['options'], 'percent'));
    }

    public function test_rename_keeps_labels_from_form_issue_and_csv_is_bom_encoded(): void
    {
        $poll = $this->poll();
        $choice = $poll->questions[0]->options[0];
        $link = $this->link($poll);
        $open = $this->open($link);
        $this->browser($open);
        $choice->update(['text' => 'Новый текст варианта']);
        $poll->questions[0]->update(['text' => 'Новый текст вопроса']);
        $this->post('/'.$link->code, [
            'form_token' => $this->formToken($open), 'answers' => [$choice->question_id => $choice->id],
        ])->assertRedirect('/'.$link->code.'/thanks');
        $response = PollResponse::firstOrFail();
        $this->assertSame('Любимый спорт?', $response->answers()->first()->question_text);
        $this->assertSame('Футбол', $response->answers()->first()->choices()->first()->pivot->option_text);
        $this->actingAs($this->user('analyst'));
        $csv = $this->get("/admin/polls/$poll->id/responses/export")->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFID;", $csv);
        $this->assertStringContainsString("Любимый спорт?\nФутбол", $csv);
    }

    public function test_api_requires_token_even_when_poll_is_missing(): void
    {
        $this->getJson('/api/polls/999999/stats')->assertUnauthorized()->assertJsonStructure(['message']);
    }

    public function test_api_structure_and_token_revocation(): void
    {
        $poll = $this->poll();
        $choice = $poll->questions[0]->options[0];
        $this->sample($poll, $this->link($poll), [$choice->question_id => $choice->id]);
        $secret = str_repeat('e', 64);
        $token = ApiToken::create(['title' => 'Tests', 'token_hash' => hash('sha256', $secret), 'user_id' => $this->user()->id]);

        $this->withToken($secret)->getJson("/api/polls/$poll->id/stats")->assertOk()
            ->assertJsonPath('poll.responses_count', 1)->assertJsonPath('questions.0.options.0.percent', 100)
            ->assertJsonStructure(['poll' => ['id', 'title', 'status', 'responses_count'],
                'questions' => [['id', 'type', 'text', 'answered', 'options' => [['id', 'text', 'count', 'percent']]]]]);
        $token->update(['revoked_at' => now()]);
        $this->getJson("/api/polls/$poll->id/stats")->assertUnauthorized();
    }

    public function test_api_throttles_by_token_after_sixty_requests(): void
    {
        $poll = $this->poll();
        $secret = str_repeat('b', 64);
        ApiToken::create(['title' => 'Tests', 'token_hash' => hash('sha256', $secret), 'user_id' => $this->user()->id]);
        $this->withToken($secret);
        for ($i = 0; $i < 60; $i++) {
            $this->getJson("/api/polls/$poll->id/stats")->assertOk()->assertJsonPath('poll.id', $poll->id);
        }
        $this->getJson("/api/polls/$poll->id/stats")->assertTooManyRequests();
    }

    public function test_variant_segment_combines_option_link_local_date_and_exclusion(): void
    {
        $poll = $this->poll();
        [$football, $volleyball] = $poll->questions[0]->options;
        $link = $this->link($poll);
        $other = $this->link($poll);
        $q = $football->question_id;
        $stamp = '2026-12-02 22:15:00';
        $this->sample($poll, $link, [$q => $football->id], ['submitted_at' => $stamp]);
        $this->sample($poll, $link, [$q => $volleyball->id], ['submitted_at' => $stamp]);
        $this->sample($poll, $other, [$q => $football->id], ['submitted_at' => $stamp]);
        $this->sample($poll, $link, [$q => $football->id], ['submitted_at' => '2026-12-02 21:59:59']);
        $this->sample($poll, $link, [$q => $football->id], ['submitted_at' => $stamp, 'excluded' => true]);

        $filters = ['link_id' => $link->id, 'from' => '2026-12-03', 'to' => '2026-12-03',
            'question_id' => $q, 'option_id' => $football->id];
        $this->actingAs($this->user('analyst'))->get(route('polls.stats', ['poll' => $poll] + $filters))
            ->assertOk()->assertSee('Прохождений: 1')->assertSee('100 %');
        $stats = app(PollStatistics::class)->calculate($poll, $filters);
        $this->assertSame(1, $stats['poll']['responses_count']);
        $this->assertSame([1, 0, 0], array_column($stats['questions'][0]['options'], 'count'));
    }

    public function test_audit_update_only_records_changed_fields(): void
    {
        $poll = $this->poll('draft');
        $user = $this->user();
        $this->actingAs($user)->put("/admin/categories/$poll->category_id", ['title' => 'Физкультура'])
            ->assertSessionHas('notice');
        $entry = AuditEntry::where('entity', 'categories')->firstOrFail();
        $this->assertSame($user->id, $entry->user_id);
        $this->assertSame('Спорт', $entry->old_values['title']);
        $this->assertSame('Физкультура', $entry->new_values['title']);
        $this->assertArrayNotHasKey('created_at', $entry->new_values);
    }
}
