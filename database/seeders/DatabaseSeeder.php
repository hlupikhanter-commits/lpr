<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Poll;
use App\Models\User;
use App\Services\PollEditor;
use App\Services\ShortLinks;
use App\Support\PollTime;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(PollEditor $editor, ShortLinks $links): void
    {
        DB::transaction(function () use ($editor, $links) {
            foreach (['admin' => 'toor', 'analyst' => 'an@lyst-2026'] as $role => $password) {
                User::forceCreate([
                    'login' => $role,
                    'name' => $role === 'admin' ? 'Администратор' : 'Аналитик',
                    'email' => "$role@example.test",
                    'password' => Hash::make($password),
                    'role' => $role,
                ]);
            }

            $categories = [];
            foreach ($this->media('categories') as $row) {
                $category = Category::create($row + ['normalized_title' => mb_strtolower(trim($row['title']))]);
                $categories[$category->title] = $category->id;
            }
            foreach ($this->media('polls') as $row) {
                $poll = Poll::create([
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'category_id' => $categories[$row['category']],
                    'status' => $row['status'],
                    'starts_at' => PollTime::media($row['starts_at']),
                    'ends_at' => PollTime::media($row['ends_at']),
                ]);

                $questions = array_map(function (array $question) {
                    $question['options'] = array_map(fn (string $text) => ['text' => $text], $question['options'] ?? []);

                    return $question;
                }, $row['questions']);
                $editor->syncQuestions($poll, $questions);

                if ($poll->status === 'published') {
                    $links->create($poll, ['title' => 'Демонстрационная ссылка']);
                }
            }
        });
    }

    private function media(string $name): array
    {
        return json_decode(file_get_contents(base_path("media/$name.json")), true, 512, JSON_THROW_ON_ERROR);
    }
}
