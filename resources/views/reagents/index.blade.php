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
<script>
    (function () {
        const drawer = document.getElementById('reagent-drawer'),
            overlay = document.getElementById('reagent-drawer-overlay');
        const body = document.getElementById('reagent-drawer-body'),
            full = document.getElementById('reagent-drawer-full');
        let token = 0;
        function close() {
            drawer.classList.remove('is-open');
            overlay.hidden = true;
            drawer.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('drawer-open');
        }
        async function open(href) {
            const my = ++token;
            full.href = href;
            body.innerHTML = '<p class="muted">Загрузка…</p>';
            drawer.classList.add('is-open');
            overlay.hidden = false;
            drawer.setAttribute('aria-hidden', 'false');
            document.body.classList.add('drawer-open');
            try {
                const url = new URL(href, location.href);
                url.searchParams.set('panel', '1');
                const res = await fetch(url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const html = await res.text();
                if (my === token) {
                    body.innerHTML = html;
                    drawer.scrollTop = 0;
                    body.scrollTop = 0;
                }
            } catch (e) {
                if (my === token)
                    body.innerHTML =
                        '<p class="muted">Не удалось загрузить карточку. <a href="' +
                        href +
                        '">Открыть на отдельной странице</a></p>';
            }
        }
        document.addEventListener('click', function (e) {
            const card = e.target.closest('.reagent-card');
            if (!card || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return; // ctrl/средняя кнопка — новая вкладка как обычно
            if (e.target.closest('.reagent-pick, input, button, select, textarea, label')) return; // выбор реагента не открывает панель
            const link = card.querySelector('.reagent-card-link');
            if (!link) return;
            e.preventDefault();
            open(link.href);
        });
        document.getElementById('reagent-drawer-close').addEventListener('click', close);
        overlay.addEventListener('click', close);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') close();
        });
    })();
</script>
@endpush
@endsection

@push('scripts')
<script>
    (() => {
        const list = document.getElementById('selected-reagents-list');
        const copy = document.getElementById('copy-selected-reagents');
        const chosen = new Map();
        const results = document.querySelector('.grid');
        const pagination = document.getElementById('reagent-pagination');
        const status = document.getElementById('reagent-load-status');
        let loading = false,
            finished = false,
            filtering = false,
            loadGeneration = 0;
        function syncVisibleSelections() {
            results.querySelectorAll('.reagent-pick-input').forEach((cb) => {
                cb.checked = chosen.has(cb.value);
            });
        }
        document.addEventListener('reagent:filters-loading', () => {
            loadGeneration++;
            loading = false;
            filtering = true;
            if (status) observer.unobserve(status);
        });
        document.addEventListener('reagent:filters-updated', () => {
            finished = false;
            loading = false;
            filtering = false;
            syncVisibleSelections();
            if (status) status.textContent = 'Прокрути вниз — каталог подгрузит следующую порцию.';
            if (status) observer.observe(status);
        });
        document.addEventListener('reagent:filters-failed', () => {
            filtering = false;
            if (status && !finished) observer.observe(status);
        });
        function render() {
            list.replaceChildren();
            if (!chosen.size) {
                const empty = document.createElement('span');
                empty.className = 'muted';
                empty.textContent = 'Пока ничего не выбрано.';
                list.append(empty);
                return;
            }
            for (const [id, item] of chosen) {
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'tag selected-reagent-chip';
                chip.textContent = item.name + (item.proto ? ' · ' + item.proto : '') + ' ×';
                chip.title = 'Убрать из выбранного';
                chip.addEventListener('click', () => {
                    chosen.delete(id);
                    const cb = [...document.querySelectorAll('.reagent-pick-input')].find((c) => c.value === id);
                    if (cb) cb.checked = false;
                    render();
                });
                list.append(chip);
            }
        }
        document.addEventListener('change', (e) => {
            const cb = e.target.closest('.reagent-pick-input');
            if (!cb) return;
            if (cb.checked) chosen.set(cb.value, { name: cb.dataset.name || '', proto: cb.dataset.proto || '' });
            else chosen.delete(cb.value);
            render();
        });
        copy?.addEventListener('click', async () => {
            const text = [...chosen.values()]
                .map((x) => x.name + (x.proto ? ' [' + x.proto + ']' : ''))
                .join('\n');
            if (!text) {
                copy.textContent = 'Сначала выбери реагенты';
                return;
            }
            try {
                await navigator.clipboard.writeText(text);
                copy.textContent = 'Скопировано ✓';
            } catch (e) {
                copy.textContent = text;
            }
        });
        function nextLink() {
            return (
                pagination?.querySelector('a[rel="next"]') ||
                pagination?.querySelector('a[aria-label*="Next"],a[aria-label*="Следующ"]')
            );
        }
        async function loadMore() {
            if (loading || finished || filtering) return;
            const link = nextLink();
            if (!link) {
                finished = true;
                if (status) status.textContent = 'Все химикаты загружены.';
                if (status) observer.unobserve(status);
                return;
            }
            loading = true;
            const generation = loadGeneration;
            if (status) status.textContent = 'Загружаю ещё химикаты…';
            try {
                const response = await fetch(link.href, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                });
                if (!response.ok) throw new Error('HTTP ' + response.status);
                const html = await response.text();
                if (generation !== loadGeneration) return;
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const cards = [...doc.querySelectorAll('.grid .reagent-card')];
                if (!cards.length) {
                    finished = true;
                    if (status) status.textContent = 'Все химикаты загружены.';
                    if (status) observer.unobserve(status);
                    return;
                }
                cards.forEach((card) => results.append(card));
                syncVisibleSelections();
                const nextPagination = doc.getElementById('reagent-pagination');
                if (nextPagination && pagination) pagination.innerHTML = nextPagination.innerHTML;
                else finished = true;
                if (!nextLink()) finished = true;
                if (status)
                    status.textContent = finished
                        ? 'Все химикаты загружены.'
                        : 'Прокрути вниз для следующей порции.';
                if (finished && status) observer.unobserve(status);
            } catch (error) {
                if (generation === loadGeneration && status)
                    status.textContent =
                        'Не удалось загрузить следующую порцию. Прокрути ещё раз, чтобы повторить.';
            } finally {
                if (generation === loadGeneration) loading = false;
            }
        }
        const observer = new IntersectionObserver(
            (entries) => {
                if (entries.some((e) => e.isIntersecting)) loadMore();
            },
            { rootMargin: '700px' }
        );
        if (status) observer.observe(status);
    })();
</script>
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
    <script src="{{ asset('js/reagents.js') }}" defer></script>
@endpush
