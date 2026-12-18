@extends('layouts.app')
@section('title', 'Рецепты взрывчатки')
@section('content')
<section class="hero compact-hero ord-recipes__hero">
    <div class="eyebrow">[08.1] // USER RECIPE ARCHIVE</div>
    <h1>Рецепты взрывчатки<span class="accent"></span></h1>
    <p class="muted">Каталог игровых составов Space Stories. Общие рецепты доступны всем; приватные видны только владельцу.</p>
    <div class="ord-module-actions">
        <a class="button button-outline" href="{{ route('tools.ordnance') }}">← Вернуться в калькулятор</a>
        @auth
            <a class="button" href="{{ route('tools.ordnance.recipes', ['scope' => 'mine']) }}">Мои рецепты</a>
        @else
            <a class="button" href="{{ route('login') }}">Войти для создания рецепта</a>
        @endauth
    </div>
</section>

<nav class="ord-recipes__tabs" aria-label="Разделы рецептов">
    <a class="{{ $scope === 'public' ? 'is-active' : '' }}" href="{{ route('tools.ordnance.recipes', ['sort' => $sort]) }}">Общий каталог</a>
    @auth
        <a class="{{ $scope === 'mine' ? 'is-active' : '' }}" href="{{ route('tools.ordnance.recipes', ['scope' => 'mine']) }}">Мои рецепты</a>
        <a class="{{ $scope === 'favorites' ? 'is-active' : '' }}" href="{{ route('tools.ordnance.recipes', ['scope' => 'favorites']) }}">Избранное</a>
    @endauth
</nav>

@if($scope === 'public')
    <div class="ord-recipes__sort">
        <a class="{{ $sort === 'top' ? 'is-active' : '' }}" href="{{ route('tools.ordnance.recipes', ['sort' => 'top']) }}">Топ рейтинга</a>
        <a class="{{ $sort === 'month' ? 'is-active' : '' }}" href="{{ route('tools.ordnance.recipes', ['sort' => 'month']) }}">За 30 дней</a>
        <a class="{{ $sort === 'new' ? 'is-active' : '' }}" href="{{ route('tools.ordnance.recipes', ['sort' => 'new']) }}">Новые</a>
    </div>
@endif

<div class="ord-recipes__list">
@forelse($recipes as $recipe)
    @php
        $payload = $recipe->payload ?? [];
        $mix = $payload['mix'] ?? [];
        $volume = array_sum(array_map('floatval', $mix));
        $average = (float) ($recipe->ratings_avg_rating ?? 0);
        $isOwner = auth()->id() === $recipe->user_id;
        $casingNames = [
            'RMC80mmMortarCameraWarhead' => 'Камера-боеголовка миномёта 80 мм',
            'RMC80mmMortarShell' => 'Миномётный снаряд 80 мм',
            'RMC80mmMortarWarhead' => 'Боеголовка миномёта 80 мм',
            'RMC88mmRocketTube' => 'Труба ракеты 88 мм',
            'RMC88mmRocketWarhead' => 'Боеголовка ракеты 88 мм',
            'RMCC4PlasticCasing' => 'Пластид C4',
            'RMCCasingBase' => 'Базовый корпус',
            'RMCM15GrenadeCasing' => 'Граната M15',
            'RMCM20MineCasing' => 'Мина M20',
            'RMCM40GrenadeCasing' => 'Граната M40',
        ];
    @endphp
    <article class="ord-recipe-card">
        <div class="ord-recipe-card__top">
            <div>
                <div class="ord-recipe-card__meta">
                    <span class="ord-recipe-card__visibility {{ $recipe->visibility === 'private' ? 'is-private' : 'is-public' }}">{{ $recipe->visibility === 'private' ? 'Личный' : 'Общий' }}</span>
                    <span>Автор: {{ $recipe->user?->name ?? 'Удалённый пользователь' }}</span>
                    <span>{{ $recipe->created_at->format('d.m.Y') }}</span>
                </div>
                <h2>{{ $recipe->title }}</h2>
            </div>
            <div class="ord-recipe-card__rating">
                <strong>★ {{ $recipe->ratings_count ? number_format($average, 2, ',', ' ') : '—' }}</strong>
                <small>{{ $recipe->ratings_count }} оценок</small>
            </div>
        </div>
        @if($recipe->description)
            <p class="ord-recipe-card__description">{{ $recipe->description }}</p>
        @endif
        <div class="ord-recipe-card__stats">
            <span>Корпус: <b>{{ $casingNames[$payload['casing'] ?? ''] ?? ($payload['casing'] ?? '—') }}</b></span>
            <span>Реагентов: <b>{{ count($mix) }}</b></span>
            <span>Объём: <b>{{ number_format($volume, 1, ',', ' ') }}</b></span>
            <span>Гаситель: <b>{{ !empty($payload['damp']) ? 'Да' : 'Нет' }}</b></span>
        </div>
        <div class="ord-recipe-card__mix">
            @foreach($mix as $id => $amount)
                <span>{{ $names[$id] ?? $id }} <b>{{ number_format((float) $amount, 1, ',', ' ') }}</b></span>
            @endforeach
        </div>
        <div class="ord-recipe-card__actions">
            <a class="button button-small" href="{{ route('tools.ordnance', ['recipe' => $recipe->id]) }}">{{ $isOwner ? 'Открыть для изменения' : 'Загрузить в калькулятор' }}</a>
            @auth
                <form method="POST" action="{{ route('tools.ordnance.recipes.favorite', $recipe) }}">@csrf
                    <button class="button button-outline button-small" type="submit">{{ in_array($recipe->id, $favoriteIds, true) ? 'Убрать из избранного' : 'В избранное' }}</button>
                </form>
                @if(!$isOwner && $recipe->visibility === 'public')
                    <form method="POST" action="{{ route('tools.ordnance.recipes.rate', $recipe) }}" class="ord-recipe-rate">
                        @csrf
                        <label>Оценить
                            <select name="rating" aria-label="Оценка от 1 до 5">
                                @for($score = 5; $score >= 1; $score--)
                                    <option value="{{ $score }}" @selected((int) ($myRatings[$recipe->id] ?? 0) === $score)>{{ $score }} ★</option>
                                @endfor
                            </select>
                        </label>
                        <button class="button button-outline button-small" type="submit">{{ isset($myRatings[$recipe->id]) ? 'Изменить оценку' : 'Оценить' }}</button>
                    </form>
                @endif
                @if($isOwner || auth()->user()->isAdmin())
                    <form method="POST" action="{{ route('tools.ordnance.recipes.destroy', $recipe) }}" onsubmit="return confirm('Удалить рецепт без возможности восстановления?')">
                        @csrf
                        @method('DELETE')
                        <button class="button button-danger button-small" type="submit">Удалить</button>
                    </form>
                @endif
            @else
                <a class="button button-outline button-small" href="{{ route('login') }}">Войти, чтобы оценить</a>
            @endauth
        </div>
    </article>
@empty
    <div class="panel empty-state">
        <h2>{{ $scope === 'mine' ? 'У тебя пока нет сохранённых рецептов' : ($scope === 'favorites' ? 'Избранное пока пусто' : 'В каталоге пока нет рецептов') }}</h2>
        <p class="muted">{{ $scope === 'mine' ? 'Собери состав в калькуляторе и нажми «Сохранить рецепт».' : ($scope === 'favorites' ? 'Добавляй понравившиеся общие рецепты в избранное.' : 'Стань первым: сохрани игровой состав и опубликуй его в общий каталог.') }}</p>
        <a class="button" href="{{ route('tools.ordnance') }}">Открыть калькулятор</a>
    </div>
@endforelse
</div>
{{ $recipes->links() }}
@endsection
