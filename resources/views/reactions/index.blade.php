@extends('layouts.app')
@section('title', 'Калькулятор и каталог рецептов')
@section('content')
<section class="hero">
    <div class="eyebrow">[02] // ХИМИЧЕСКИЙ КАЛЬКУЛЯТОР</div>
    <h1>Каталог реакций<span class="accent">_</span></h1>
    <p class="lead">Игровые рецепты Space Station 14. Выбранный источник: {{ $selectedSourceLabel ?? 'все форки' }}.</p>
</section>
<div class="section-heading"><h2>Параметры реакции</h2></div>
<form class="panel form-panel" action="{{ route('reactions.index') }}" method="GET">
    <x-reagent-search-select name="reagent" label="Результат" :reagents="$reagents" :selected="$selected"/>
    <label>
        Желаемый объём
        <input name="quantity" type="number" min="0.01" max="10000" step="0.01" value="{{ $quantity }}" required>
    </label>
    <button class="button" type="submit">Рассчитать →</button>
</form>
@if($selected)
    <section class="panel form-panel">
        <div class="eyebrow">РЕЗУЛЬТАТ // {{ $selected->name }}</div>
        <p class="muted">Источник расчёта: {{ (config('game_sources', [])[$calculationSource]['name'] ?? ($calculationSource ?: 'не указан')) }}.</p>
        @if($recipeUnavailable)
            <p class="notice">Указанный рецепт недоступен. Выбран другой вариант, если он найден.</p>
        @endif
        @if($alternatives)
            <form action="{{ route('reactions.index') }}" method="GET" class="form-panel">
                <input type="hidden" name="reagent" value="{{ $selected->id }}">
                <label>Вариант рецепта
                    <select name="recipe" data-no-select-search>
                        @foreach($alternatives as $option)
                            <option value="{{ $option['id'] }}" @selected($option['id'] === ($reaction['id'] ?? null))>
                                {{ $option['name'] }} · {{ $option['source'] ?? '—' }}
                                @if($option['state'] !== 'available') (требуется проверка) @endif
                            </option>
                        @endforeach
                    </select>
                </label>
                <label>
                    Объём <input name="quantity" type="number" min="0.01" max="10000" step="0.01" value="{{ $quantity }}" required>
                </label>
                <button class="button button-outline" type="submit">Применить рецепт</button>
            </form>
        @endif
        @if($reaction)
            <h2>{{ $reaction['name'] }}</h2>
            @if($reaction['state'] === 'available')
                <p class="muted">Для {{ $quantity }} ед. игрового продукта потребуется:</p>
                <ul class="list">
                    @foreach($ingredients as $ingredient)
                        <li>
                            {{ $ingredient['name'] }} — <strong>{{ $ingredient['quantity'] }} ед.</strong>
                            @if($ingredient['role'] === 'catalyst')<span class="tag">КАТАЛИЗАТОР · НЕ РАСХОДУЕТСЯ</span>@endif
                        </li>
                    @endforeach
                </ul>
                @include('reactions.partials.conditions', ['conditions' => $reaction['conditions']])
                <a class="button button-outline" href="{{ route('tools.trees', ['reagent' => $selected->id, 'recipe' => $reaction['id']]) }}">Дерево синтеза →</a>
            @elseif($reaction['state'] === 'modified')
                <p class="notice">Рецепт изменён в выбранном форке. Точные данные варианта отсутствуют; расчёт не выполняется.</p>
            @else
                <p class="notice">Рецепт неполный или содержит недоступные компоненты. Расчёт не выполняется.</p>
            @endif
        @else
            <p>Опубликованного рецепта для выбранного источника нет.</p>
        @endif
    </section>
@endif
<div class="section-heading"><h2>Каталог реакций // {{ $directory->total() }}</h2></div>
@if(!$selectedSourceLabel)
    <p class="muted">Общий каталог показывает импортированные записи всех источников. При открытии рецепта его компоненты проверяются для конкретного игрового форка.</p>
@endif
<form class="toolbar" action="{{ route('reactions.index') }}" method="GET">
    <label>
        ПОИСК <input type="search" name="q" maxlength="100" value="{{ $q }}" placeholder="Название или ID реагента">
    </label>
    <label>
        ИСКАТЬ ПО
        <select name="by" data-no-select-search>
            <option value="all" @selected($by === 'all')>Всем полям</option>
            <option value="product" @selected($by === 'product')>Результату</option>
            <option value="ingredient" @selected($by === 'ingredient')>Ингредиентам и катализаторам</option>
        </select>
    </label>
    <button class="button" type="submit">Найти →</button>
    <a class="button button-outline" href="{{ route('reactions.index') }}">Сбросить</a>
</form>
<div class="grid">
    @forelse($directory as $entry)
        <article class="card">
            <div class="card-top">
                <span class="tag">{{ $entry['source'] ?? 'Источник не указан' }}</span>
                <span class="muted">#{{ $entry['id'] }}</span>
            </div>
            <h3>{{ $entry['product'] }}</h3>
            <p>{{ $entry['name'] }} @if($entry['upstream_id']) · {{ $entry['upstream_id'] }} @endif</p>
            <p class="muted">Компоненты: {{ collect($entry['inputs'])->map(fn ($input) => $input['name'].($input['role'] === 'catalyst' ? ' (катализатор)' : ''))->join(', ') ?: 'Не указаны' }}</p>
            @if($entry['state'] === 'available')
                @include('reactions.partials.conditions', ['conditions' => $entry['conditions']])
            @elseif($entry['state'] === 'modified')<span class="tag">ИЗМЕНЁН В ФОРКЕ</span>
            @else <span class="tag">НЕПОЛНЫЕ ДАННЫЕ</span>@endif
            <p>
                <a href="{{ route('reactions.index', ['reagent' => $entry['product_id'], 'recipe' => $entry['id'], 'q' => $q, 'by' => $by]) }}">Открыть рецепт →</a>
            </p>
        </article>
    @empty
        <div class="panel">Реакции не найдены. Проверьте поисковый запрос и выбранный игровой источник.</div>
    @endforelse
</div>
{{ $directory->links() }}
@endsection
