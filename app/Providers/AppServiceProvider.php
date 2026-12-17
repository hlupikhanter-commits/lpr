<?php

namespace App\Providers;

use App\Models\ApiToken;
use App\Models\Category;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollResponse;
use App\Models\Question;
use App\Models\ShortLink;
use App\Observers\AuditObserver;
use App\Policies\AdminPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $origin = config('app.url');
        if (is_string($origin) && parse_url($origin, PHP_URL_SCHEME) === 'https') {
            URL::useOrigin($origin);
            URL::forceScheme('https');
        }

        Gate::define('manage-polls', [AdminPolicy::class, 'mutate']);
        foreach ([Category::class, Poll::class, PollOption::class, PollResponse::class, Question::class, ShortLink::class, ApiToken::class] as $model) {
            $model::observe(AuditObserver::class);
        }

        RateLimiter::for('poll-submit', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('poll-api', fn (Request $request) => Limit::perMinute(60)->by('token:'.$request->attributes->get('token_id')));
    }
}
