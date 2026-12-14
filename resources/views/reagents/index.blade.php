@extends('layouts.app')
@section('title', 'Химикаты по форкам')
@section('content')
<section class="hero">
    <div class="eyebrow">[01] // ХИМИЧЕСКИЙ ОТДЕЛ · МУЛЬТИФОРК</div>
    <h1>Каталог химикатов<span style="color:var(--green)"></span></h1>
    <p class="lead">Справочник реагентов и рецептов Space Station 14. Выберите игровой форк, чтобы посмотреть химикаты и реакции именно этой сборки, или используйте общий каталог.</p>
</section>

<div class="active-source-strip">
    <span class="eyebrow">ACTIVE SOURCE</span>
    <strong>{{ $selectedSourceLabel ?? 'Все форки' }}</strong>
    <span class="muted">Источник химии настраивается отдельно от форков экипировки и ботаники.</span>
</div>



<div class="section-heading">
    <div>
        <div class="eyebrow">LOCAL CHEMISTRY DATABASE</div>
        <h2>
            {{ $selectedSourceLabel ? 'Химикаты // '.$selectedSourceLabel : 'Общий каталог химикатов' }}<span class="muted">// <span id="reagent-total">{{ $reagents->total() }}</span></span>
        </h2>
    </div>
</div>

<!-- <div class="panel reagent-selection-panel"> -->
    <!-- <div class="section-heading"><div><h3>Быстрый выбор реагентов</h3><p class="muted">Отметь реагенты в результатах поиска — список выбранного можно скопировать для рецепта или заметок.</p></div><button type="button" class="button button-outline" id="copy-selected-reagents">Копировать выбранное</button></div> -->
    <!-- <div id="selected-reagents-list" class="selected-reagents-list"><span class="muted">Пока ничего не выбрано.</span></div> -->
<!-- </div> -->
<form id="reagent-filter-form" class="toolbar" action="{{ route('reagents.index', [], false) }}" method="GET">
    <label>
        ПОИСК
        <input name="q" type="search" maxlength="100" value="{{ request('q') }}" placeholder="Название, описание или ID...">
    </label>
    <label>
        КАТЕГОРИЯ
        <select name="category">
            <option value="">Все категории</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
    </label>
    <label>
        НАЗНАЧЕНИЕ
        <select name="purpose">
            <option value="">Все назначения</option>
            @foreach($purposes as $key => $label)
                <option value="{{ $key }}" @selected(request('purpose') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>
        ЭФФЕКТ
        <select name="effect">
            <option value="">Все эффекты</option>
            @foreach($effectLabels as $key => $label)
                <option value="{{ $key }}" @selected(request('effect') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>
        СОРТИРОВКА
        <select name="sort">
            <option value="priority" @selected(request('sort', 'priority') === 'priority')>Медицина сначала</option>
            <option value="name" @selected(request('sort') === 'name')>Название</option>
            <option value="effects" @selected(request('sort') === 'effects')>Эффекты</option>
            <option value="category" @selected(request('sort') === 'category')>Категория</option>
        </select>
    </label>
    <label>
        ПОРЯДОК
        <select name="direction">
            <option value="asc" @selected(request('direction', 'asc') === 'asc')>По возрастанию</option>
            <option value="desc" @selected(request('direction') === 'desc')>По убыванию</option>
        </select>
    </label>
    <label class="reagent-unique-toggle">
        <input type="checkbox" name="show_empty" value="1" @checked(request()->boolean('show_empty'))>
        Показывать реагенты без описания и эффектов
    </label>
    <label class="reagent-unique-toggle">
        <input type="checkbox" name="unique_only" value="1" @checked(request()->boolean('unique_only')) @disabled(!$selectedSource || $selectedSource === 'vanilla')>
        Собственные и изменённые записи выбранного форка
    </label>
    <button class="button" type="submit" data-auto-filter-fallback>Найти →</button>
    <a class="button button-outline" href="{{ route('reagents.index', [], false) }}">Сбросить фильтры</a>
</form>
<p class="muted">Реагенты с известным источником, рецептом или участием в опубликованных реакциях остаются видимыми. Метки отличий относятся к импортированным игровым данным; отсутствие метки не подтверждает совпадение форков.</p>

<div class="grid">
    @forelse($reagents as $reagent)
        <article class="card reagent-card reagent-selectable" data-reagent-id="{{ $reagent->id }}" data-reagent-name="{{ $reagent->name }}" data-reagent-proto="{{ $reagent->upstream_id }}">
            <!-- <label class="reagent-pick"><input class="reagent-pick-input" type="checkbox" value="{{ $reagent->id }}" data-name="{{ $reagent->name }}" data-proto="{{ $reagent->upstream_id }}"><span>Выбрать реагент</span></label> -->
            <a class="reagent-card-link" href="{{ route('reagents.show', $reagent) }}">
            <div class="card-top">
                <span class="tag">{{ $reagent->category->name }}</span>
                <span class="muted">#{{ str_pad($reagent->id, 4, '0', STR_PAD_LEFT) }}</span>
            </div>
            <h3 class="item-name">{{ $reagent->name }} ↗</h3>
            @if($reagent->color)
                <div class="reagent-color-info" title="Цвет реагента {{ $reagent->color }}">
                    <span class="reagent-color-swatch" style="--reagent-color: {{ preg_match('/^#[0-9a-fA-F]{6}$/', $reagent->color) ? $reagent->color : '#777777' }}"></span>
                    <span>
                        <strong>Цвет:</strong> {{ \App\Support\GameDataPresenter::colorName($reagent->color) ?? 'не определён' }}
                        <code>{{ $reagent->color }}</code>
                    </span>
                </div>
            @endif
            @if($reagent->source_fork)
                <small class="source-label">
                    <span class="source-dot"></span>{{ $sources->firstWhere('key', $reagent->source_fork)['label'] ?? $reagent->source_fork }}
                    @if($reagent->source_fork === 'vanilla' && $selectedSource && $selectedSource !== 'vanilla') · исходная запись @elseif($selectedSource && $reagent->source_fork === $selectedSource) · собственная запись @endif
                    @if($reagent->upstream_id) · {{ $reagent->upstream_id }} @endif
                </small>
            @endif
            <!-- @include('reagents.partials.fork-changes', ['changes' => \App\Support\ReagentCatalog::forkChanges($reagent, $reactionIndex, $selectedSource), 'compact' => true]) -->
            <p>{{ Str::limit($reagent->description, 115) }}</p>
            <p class="muted">{{ implode(' · ', \App\Support\ReagentClassifier::classify($reagent)) }}</p>
            @php($fx = \App\Support\ReagentEffectPresenter::forReagent($reagent))
            @if(count($fx['summary']) > 0)
                @include('reagents.partials.effect-chips', ['chips' => $fx['summary']])
            @endif
            @if($reagent->extra_data['plantEffects'] ?? null)
                @include('reagents.partials.effect-chips', ['chips' => \App\Support\ReagentEffectPresenter::plantEffects($reagent), 'heading' => 'ЭФФЕКТЫ НА РАСТЕНИЯ'])
            @elseif(!$fx['summary'] && ($reagent->extra_data['effectTags'] ?? null))
                <span class="eyebrow">ЭФФЕКТ // {{ implode(', ', array_filter($reagent->extra_data['effectTags'], 'is_string')) }}</span>
            @endif
            @if($reagent->extra_data['flavor'] ?? null)
                <p class="card-extra">
                    <strong>Вкус / запах:</strong>
                    {{ is_array($reagent->extra_data['flavor']) ? implode(', ', $reagent->extra_data['flavor']) : $reagent->extra_data['flavor'] }}
                </p>
            @endif
            @if($reagent->extra_data['obtainSources'] ?? null)
                <p class="card-extra">
                    <strong>Где получить:</strong>
                    {{ collect($reagent->extra_data['obtainSources'])->map(fn($v) => is_string($v) ? $v : ($v['name'] ?? $v['description'] ?? null))->filter()->implode(' · ') }}
                </p>
            @endif
            @if($reagent->extra_data['overdose'] ?? null)
                <p>
                    <strong>Передозировка:</strong>
                    {{ is_scalar($reagent->extra_data['overdose']) ? $reagent->extra_data['overdose'] : json_encode($reagent->extra_data['overdose'], JSON_UNESCAPED_UNICODE) }}
                </p>
            @endif
            @if($reagent->extra_data['criticalOverdose'] ?? null)
                <p>
                    <strong>Критическая передозировка:</strong>
                    {{ is_scalar($reagent->extra_data['criticalOverdose']) ? $reagent->extra_data['criticalOverdose'] : json_encode($reagent->extra_data['criticalOverdose'], JSON_UNESCAPED_UNICODE) }}
                </p>
            @endif
            @if(!empty($reagent->extra_data['isDispenser']))
                <span class="tag">Раздатчик (по экспорту)</span>
            @endif
            @if(isset($reactionIndex['used'][$reagent->id]))
                <span class="tag">Участвует в реакциях базы</span>
            @endif
            <span class="tag">{{ \App\Support\ReagentCatalog::recipeLabel($reagent, $reactionIndex) }}</span>
            </a>
        </article>
    @empty
    <div class="panel">Ничего не найдено. Выберите другой форк или измените параметры поиска.</div>
    @endforelse
</div>
<div id="reagent-pagination" hidden aria-hidden="true">
    @if($reagents->hasMorePages())
        <a rel="next" href="?{{ http_build_query(array_merge(request()->query(), ['page' => $reagents->currentPage() + 1])) }}"></a>
    @endif
</div>
<p class="muted" id="reagent-load-status" aria-live="polite" style="text-align:center">Прокрути вниз — каталог подгрузит следующую порцию.</p>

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
@endpush
@endsection

@push('scripts')
@vite('resources/js/pages/reagent-selection.js')
@endpush
<style>
    .reagent-unique-toggle {
        display: flex;
        align-items: center;
        gap: 0.45rem;
    }
    .reagent-unique-toggle input {
        width: auto;
    }
    .reagent-selectable {
        position: relative;
    }
    .reagent-pick {
        display: flex;
        align-items: center;
        gap: 0.45rem;
        font-size: var(--fs-sm);
        color: var(--muted, #9bb);
        margin-bottom: 0.55rem;
        cursor: pointer;
    }
    .reagent-pick input {
        width: auto;
    }
    .reagent-card-link {
        display: block;
        color: inherit;
        text-decoration: none;
    }
    .reagent-card-link:hover h3 {
        text-decoration: underline;
    }
    .reagent-selection-panel {
        margin: 1rem 0;
    }
    .selected-reagents-list {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    .selected-reagent-chip {
        cursor: pointer;
        border: 1px solid var(--line, #344);
    }
</style>

@push('scripts')
    <script src="{{ asset('js/reagents.min.js') }}" defer></script>
@endpush
