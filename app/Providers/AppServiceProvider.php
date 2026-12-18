<?php

namespace App\Providers;

use App\Support\DataFreshness;
use App\Support\CatalogSources;
use App\Support\ForkContext;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\URL;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        if (app()->environment('production') || request()->header('x-forwarded-proto') === 'https') {
            URL::forceScheme('https');
        }
        View::composer('layouts.app', function ($view): void {
            $context = ForkContext::context(request());
            $selectedSource = ForkContext::selected(request(), $context);
            $sources = CatalogSources::directory($context);
            $selectedSourceLabel = $sources->firstWhere('key', $selectedSource)['label'] ?? null;
            $sourceContextLabel = match ($context) { 'equipment' => 'броня и оружие', 'botany' => 'ботаника', default => 'химикаты и рецепты' };
            $dataNotice = DataFreshness::kick();
            $view->with(compact('sources', 'selectedSource', 'selectedSourceLabel', 'context', 'sourceContextLabel', 'dataNotice'));
        });
    }
}
