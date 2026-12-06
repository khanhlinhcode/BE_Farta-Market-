<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use App\Services\Rag\ChatAnswerVerifier;
use App\Services\Rag\HybridKnowledgeRetriever;
use App\Services\Rag\KnowledgeCorpus;
use App\Services\Rag\LexicalRetriever;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(KnowledgeCorpus::class, fn () => new KnowledgeCorpus(
            base_path((string) config('services.ai_chat.knowledge_path', 'docs/ai')),
        ));
        $this->app->singleton(LexicalRetriever::class);
        $this->app->singleton(HybridKnowledgeRetriever::class);
        $this->app->singleton(ChatAnswerVerifier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('admin-login', function (Request $request) {
            return Limit::perMinute(5)->by($request->input('email').'|'.$request->ip());
        });

        RateLimiter::for('guest-orders', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('sepay-webhook', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });
    }
}
