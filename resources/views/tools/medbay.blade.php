@extends('layouts.app')
@section('title', 'What Heals? — Медбей')
@section('content')
<section class="hero compact-hero">
    <div class="eyebrow">[06] // MEDICAL ANALYSIS</div>
    <h1>What Heals?<span class="accent"></span></h1>
    <p class="lead">Подбор лечебных реагентов по фактическим эффектам. Источник химии: {{ $sourceName }}.</p>
</section>

<form class="medbay-filters panel" method="GET" action="{{ route('tools.medbay') }}">
    <div class="medbay-filters-heading">
        <span class="eyebrow">ПАРАМЕТРЫ ПОИСКА</span>
        <span class="medbay-results-count">{{ $total }} реагентов</span>
    </div>
    <div class="medbay-filter-fields">
        <label>
            <span>ТИП УРОНА</span>
            <select name="damage">
                <option value="">Все типы урона</option>
                @foreach($damageOptions as $id => $label)
                    <option value="{{ $id }}" @selected($damage === $id)>{{ $label }} ({{ $id }})</option>
                @endforeach
            </select>
        </label>
        <label>
            <span>ВИД / РАСА</span>
            <select name="species">
                <option value="">Все виды</option>
                @foreach($speciesOptions as $id => $label)
                    <option value="{{ $id }}" @selected($species === (string) $id)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <div class="medbay-filter-actions">
            <button class="button" type="submit">Применить фильтры</button>
            @if($damage !== '' || $species !== '')
                <a class="button button-outline" href="{{ route('tools.medbay') }}">Сбросить</a>
            @endif
        </div>
    </div>
</form>

@if($speciesOptions === [])
    <p class="notice">Данные физиологии видов пока не импортированы. Запусти обновление химии, чтобы загрузить список видов и их органов.</p>
@else
    <p class="medbay-hint">Фильтр по виду показывает только реагенты с явно извлечёнными условиями для органов этого вида. Отсутствие таких данных не означает совместимость или противопоказание.</p>
@endif

<div class="medbay-grid">
    @forelse($reagents as $row)
        @php
            $reagent = $row['reagent'];
            $availability = $row['accessibility'];
            if (is_array($availability)) {
                $availability = implode(', ', array_filter(array_map(
                    fn ($value) => is_scalar($value) ? (string) $value : null,
                    $availability
                )));
            }
            $obtain = $row['obtainSources'];
            if (is_array($obtain)) {
                $obtain = implode(', ', array_filter(array_map(
                    fn ($value) => is_scalar($value) ? (string) $value : null,
                    $obtain
                )));
            }
            $sourceConfig = config('game_sources.'.$row['sourceId'], []);
            $rowSourceName = is_array($sourceConfig) && is_string($sourceConfig['name'] ?? null)
                ? $sourceConfig['name'] : ($row['sourceId'] ?: 'Источник не указан');
            $rowSourceColor = is_array($sourceConfig) && is_string($sourceConfig['color'] ?? null)
                ? $sourceConfig['color'] : null;
            $hasSourceColor = $rowSourceColor && preg_match('/^#[0-9a-fA-F]{6}$/', $rowSourceColor);
        @endphp
        <article class="card reagent-card medbay-card">
            <div class="card-top medbay-card-top">
                <span class="tag">{{ $reagent->category?->name ?? 'Реагент' }}</span>
                <span class="medbay-card-id">#{{ str_pad($reagent->id, 4, '0', STR_PAD_LEFT) }}</span>
            </div>

            <h3 class="item-name medbay-card-title">
                <a href="{{ route('reagents.show', $reagent) }}">{{ $reagent->name }} <span aria-hidden="true">↗</span></a>
            </h3>

            @if($reagent->description)
                <p class="medbay-card-description">{{ $reagent->description }}</p>
            @endif

            <div class="medbay-source-line">
                <span class="medbay-source-dot" @if($hasSourceColor) style="--source-color: {{ $rowSourceColor }}" @endif></span>
                <span>{{ $rowSourceName }}</span>
            </div>

            <section class="medbay-card-section">
                <div class="medbay-section-heading">
                    <span class="eyebrow">ЛЕЧЕБНЫЕ ЭФФЕКТЫ</span>
                    <span class="medbay-section-count">{{ count($row['heals']) }} {{ count($row['heals']) === 1 ? 'эффект' : 'эффектов' }}</span>
                </div>
                <div class="medbay-heal-list">
                    @foreach($row['heals'] as $heal)
                        <div class="medbay-heal-item">
                            <div class="medbay-heal-name">{{ $heal['label'] }}</div>
                            <div class="medbay-heal-values">
                                <div class="medbay-stat">
                                    <span>НА ЕДИНИЦУ</span>
                                    <strong>{{ rtrim(rtrim(number_format($heal['perUnit'], 3, ',', ''), '0'), ',') }}</strong>
                                </div>
                                <div class="medbay-stat medbay-stat-rate">
                                    <span>В СЕКУНДУ</span>
                                    <strong>{{ rtrim(rtrim(number_format($heal['perSecond'], 3, ',', ''), '0'), ',') }}</strong>
                                </div>
                            </div>
                            <div class="medbay-heal-total">
                                Эффект за цикл: {{ rtrim(rtrim(number_format($heal['amount'], 3, ',', ''), '0'), ',') }}
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            <div class="medbay-card-meta">
                <div class="medbay-meta-item">
                    <span>ПЕРЕДОЗИРОВКА</span>
                    <strong>{{ is_numeric($row['overdose']) ? $row['overdose'] : '—' }}</strong>
                </div>
                <div class="medbay-meta-item">
                    <span>КРИТИЧЕСКАЯ</span>
                    <strong>{{ is_numeric($row['criticalOverdose']) ? $row['criticalOverdose'] : '—' }}</strong>
                </div>
            </div>

            @if($availability || $obtain)
                <div class="medbay-availability">
                    <span class="eyebrow">{{ $availability ? 'ДОСТУПНОСТЬ' : 'ГДЕ ПОЛУЧИТЬ' }}</span>
                    <p>{{ $availability ?: $obtain }}</p>
                </div>
            @endif
        </article>
    @empty
        <div class="panel medbay-empty">
            <span class="eyebrow">NO RESULTS</span>
            <strong>Лечебные реагенты не найдены</strong>
            <p>Измени тип урона или вид, чтобы расширить результаты поиска.</p>
        </div>
    @endforelse
</div>

<div class="medbay-pagination">
    <span>Найдено: {{ $total }}</span>
    {{ $reagents->links() }}
</div>
@endsection
