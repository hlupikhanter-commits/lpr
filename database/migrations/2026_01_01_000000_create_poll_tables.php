<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('login', 64)->unique();
            $table->enum('role', ['admin', 'analyst']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('normalized_title')->collation('utf8mb4_bin')->unique();
            $table->timestamps();
        });
        Schema::create('polls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('title')->index();
            $table->text('description');
            $table->enum('status', ['draft', 'published', 'closed'])->default('draft');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->unsignedBigInteger('responses_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['deleted_at', 'status', 'created_at']);
            $table->index(['deleted_at', 'created_at']);
            $table->index(['deleted_at', 'responses_count']);
            $table->index(['category_id', 'deleted_at']);
        });
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['single', 'multiple', 'scale', 'text']);
            $table->string('text');
            $table->boolean('required')->default(true);
            $table->unsignedInteger('position');
            $table->unsignedTinyInteger('min_choices')->nullable();
            $table->unsignedTinyInteger('max_choices')->nullable();
            $table->unsignedTinyInteger('scale_max')->nullable();
            $table->index(['poll_id', 'position']);
        });
        Schema::create('poll_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('text', 128);
            $table->unsignedInteger('position');
            $table->index(['question_id', 'position']);
        });
        Schema::create('short_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->restrictOnDelete();
            $table->string('code', 11)->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('title', 64);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('submission_limit')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->unsignedBigInteger('visits_count')->default(0);
            $table->unsignedBigInteger('responses_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('link_visits', function (Blueprint $table) {
            $table->foreignId('short_link_id')->constrained()->cascadeOnDelete();
            $table->char('browser_hash', 64);
            $table->dateTime('last_seen_at');
            $table->primary(['short_link_id', 'browser_hash']);
        });
        Schema::create('poll_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->restrictOnDelete();
            $table->foreignId('short_link_id')->constrained()->restrictOnDelete();
            $table->char('browser_hash', 64);
            $table->char('form_hash', 64)->unique();
            $table->ipAddress('ip');
            $table->text('user_agent');
            $table->dateTime('submitted_at');
            $table->unsignedInteger('duration_seconds');
            $table->boolean('suspicious');
            $table->boolean('excluded')->default(false);
            $table->unique(['short_link_id', 'browser_hash']);
            $table->index(['poll_id', 'submitted_at']);
            $table->index(['poll_id', 'excluded', 'submitted_at']);
            $table->index(['poll_id', 'short_link_id', 'submitted_at']);
        });
        Schema::create('answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_response_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->string('question_text');
            $table->unsignedInteger('position');
            $table->string('text_value', 500)->nullable();
            $table->unsignedTinyInteger('scale_value')->nullable();
            $table->boolean('answered');
            $table->unique(['poll_response_id', 'question_id']);
            $table->index(['question_id', 'scale_value']);
        });
        Schema::create('answer_choices', function (Blueprint $table) {
            $table->foreignId('answer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('poll_option_id')->constrained()->restrictOnDelete();
            $table->string('option_text', 128);
            $table->unsignedInteger('position');
            $table->primary(['answer_id', 'poll_option_id']);
            $table->index(['poll_option_id', 'answer_id']);
        });
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('title', 64);
            $table->char('token_hash', 64)->unique();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('audit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->dateTime('occurred_at')->index();
            $table->ipAddress('ip');
            $table->string('action', 40);
            $table->string('entity', 40);
            $table->unsignedBigInteger('entity_id');
            $table->json('old_values');
            $table->json('new_values');
            $table->index(['entity', 'occurred_at']);
            $table->index(['user_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        foreach (['audit_entries', 'api_tokens', 'answer_choices', 'answers', 'poll_responses', 'link_visits', 'short_links', 'poll_options', 'questions', 'polls', 'categories'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['login']);
            $table->dropColumn(['login', 'role']);
        });
    }
};
