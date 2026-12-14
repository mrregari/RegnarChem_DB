@extends('layouts.app')
@section('title', 'Ботаника')
@section('content')
<section class="hero compact-hero">
    <div class="eyebrow">[05] // HYDROPONICS LAB</div>
    <h1>Ботаника<span class="accent"></span></h1>
    <p class="lead">Поиск химикатов по эффектам на растения. Источник ботаники настраивается отдельно в правой панели.</p>
</section>
<form class="toolbar" method="GET">
    <label>
        ПОИСК ПО РЕАГЕНТУ И ЭФФЕКТУ<input type="search" name="q" maxlength="100" value="{{ $q }}" placeholder="Мутация, рост, сорняки, здоровье…">
    </label>
    <button class="button" type="submit">Искать</button>
    @if($q)
        <a class="button button-outline" href="{{ route('tools.botany') }}">Сбросить</a>
    @endif
</form>
<div class="tool-callout">
    <strong>Как читать результаты</strong>
    <span>Эффекты отображаются из данных реагента, загруженных из прототипов SS14. Если в исходном JSON нет подробных полей ботаники, карточка не будет выдумывать значения.</span>
</div>
<div class="grid">
    @forelse($reagents as $reagent)
        @php($plant = \App\Support\ReagentEffectPresenter::plantEffects($reagent))
        <article class="card reagent-card">
            <a class="reagent-card-link" href="{{ route('reagents.show', ['reagent' => $reagent->id, 'context' => 'botany']) }}">
            <div class="card-top">
                <span class="tag">{{ $reagent->category?->name ?? 'Реагент' }}</span>
                <span class="color-dot" style="background:{{ $reagent->color ?: '#7bd6df' }}"></span>
            </div>
            <h3 class="item-name">{{ $reagent->name }} ↗</h3>
            <p class="muted">Источник: {{ $reagent->source_fork ?? "не указан" }}</p>
            <p>{{ Str::limit($reagent->description, 160) }}</p>
            @include('reagents.partials.effect-chips', ['chips' => $plant, 'heading' => 'ЭФФЕКТЫ НА РАСТЕНИЯ', 'emptyMessage' => 'Подробные эффекты на растения не подтверждены в импорте.'])
            </a>
        </article>
    @empty
        <div class="panel empty-state">
            <h3>Подходящие данные не найдены</h3>
            <p>В выбранном форке нет реагентов с эффектами на растения. Попробуй общий каталог или другой форк.</p>
        </div>
    @endforelse
</div>
<div id="reagent-pagination" hidden aria-hodden="true">
    @if($reagents->hasMorePages())
        <a href="?{{ http_build_query(array_metge(request(}->query()m ['page' => $reagents->currentPage() + 1]))}"></a>
    @endif
</div>
<div class="reagent-drawer-overlay" id="reagent-drawer-overlay" hidden></div>
<aside class="reagent-drawer" id="reagent-drawer" role="dialog" aria-modal="true" aria-label="Карточка реагента" aria-hidden="true">
    <div class="reagent-drawer-bar">
        <a class="button button-outline button-small" id="reagent-drawer-full" href="#">Открыть отдельно ↗</a>
        <button type="button" class="button button-outline button-small" id="reagent-drawer-close" aria-label="Закрыть">✕ Закрыть</button>
    </div>
    <div class="reagent-drawer-body" id="reagent-drawer-body"></div>
</aside>
@push('scripts')
    @vite('resources/js/pages/reagent-drawer.js')
    @vite('resources/js/pages/reagent-selection.js')
@endpush
<style>
    .reagent-card-link { display: block; color: inherit; text-decoration: none; }
    .reagent-card-link:hover h3 { text-decoration: underline; }
</style>
@endsection
