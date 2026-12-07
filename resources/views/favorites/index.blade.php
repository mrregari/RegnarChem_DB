@extends('layouts.app')
@section('title', 'Избранное')
@section('content')
<section class="hero">
    <div class="eyebrow">ЛИЧНЫЙ АРХИВ</div>
    <h1>Избранное_</h1>
    <p class="lead">Сохранённые химикаты, билды и рецепты взрывчатки.</p>
</section>
<div class="section-heading">
    <h2>Химикаты</h2>
</div>
<div class="grid">
    @forelse($reagents as $reagent)
        <a class="card" href="{{ route('reagents.show', $reagent) }}">
            <span class="tag">РЕАГЕНТ</span>
            <h3>{{ $reagent->name }} ↗</h3>
        </a>
    @empty
        <p class="muted">Нет сохранённых химикатов.</p>
    @endforelse
</div>
<div class="section-heading">
    <h2>Снаряжение</h2>
</div>
<div class="grid">
    @forelse($loadouts as $loadout)
        <a class="card" href="{{ route('loadouts.show', $loadout) }}">
            <span class="tag">БИЛД</span>
            <h3>{{ $loadout->name }} ↗</h3>
        </a>
    @empty
        <p class="muted">Нет сохранённых билдов.</p>
    @endforelse
</div>
<div class="section-heading"><h2>Рецепты взрывчатки</h2></div>
<div class="grid">
    @forelse($ordnanceRecipes as $recipe)
        @php
            $recipeMix = $recipe->payload['mix'] ?? [];
        @endphp
        <article class="card">
            <span class="tag">РЕЦЕПТ ВЗРЫВЧАТКИ</span>
            <h3>{{ $recipe->title }}</h3>
            <p class="muted">Автор: {{ $recipe->user?->name ?? 'Удалённый пользователь' }} · {{ $recipe->visibility === 'private' ? 'Личный' : 'Общий' }}</p>
            <p>{{ collect($recipeMix)->map(fn ($amount, $id) => ($ordnanceNames[$id] ?? $id).' — '.rtrim(rtrim(number_format((float) $amount, 3, '.', ''), '0'), '.'))->implode(', ') }}</p>
            <a class="button button-small" href="{{ route('tools.ordnance', ['recipe' => $recipe->id]) }}">Открыть в калькуляторе</a>
        </article>
    @empty
        <p class="muted">Нет сохранённых рецептов взрывчатки.</p>
    @endforelse
</div>
@endsection
