@extends('layouts.app')
@section('title', 'What Heals? — Медбей')
@section('content')
<section class="hero compact-hero">
    <div class="eyebrow">[06] // MEDICAL ANALYSIS</div>
    <h1>What Heals?<span class="accent"></span></h1>
    <p class="lead">Таблица лечения по фактическим эффектам реагентов. Источник химии: {{ $sourceName }}.</p>
</section>

<form class="medbay-filters" method="GET" action="{{ route('tools.medbay') }}">
    <label>
        ТИП УРОНА
        <select name="damage">
            <option value="">Все типы урона</option>
            @foreach($damageOptions as $id => $label)
                <option value="{{ $id }}" @selected($damage === $id)>{{ $label }} ({{ $id }})</option>
            @endforeach
        </select>
    </label>
    <label>
        ВИД / РАСА
        <select name="species">
            <option value="">Все виды</option>
            @foreach($speciesOptions as $id => $label)
                <option value="{{ $id }}" @selected($species === (string) $id)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <button class="button" type="submit">Применить</button>
    @if($damage !== '' || $species !== '')
        <a class="button button-outline" href="{{ route('tools.medbay') }}">Сбросить</a>
    @endif
</form>

@if($speciesOptions === [])
    <p class="notice">Данные физиологии видов пока не импортированы. Запусти обновление химии, чтобы загрузить список видов и их органов.</p>
@else
    <p class="medbay-hint">Фильтр по виду показывает только реагенты с явно извлечёнными условиями для органов этого вида. Отсутствие таких данных не означает совместимость или противопоказание.</p>
@endif

<div class="medbay-table-wrap">
    <table class="medbay-table">
        <thead>
            <tr>
                <th>Реагент</th>
                <th>Лечение</th>
                <th>Лечение / ед.</th>
                <th>Темп</th>
                <th>Передозировка</th>
                <th>Доступность</th>
                <th>Источник</th>
            </tr>
        </thead>
        <tbody>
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
                        ? $sourceConfig['name'] : ($row['sourceId'] ?: '—');
                    $rowSourceColor = is_array($sourceConfig) && is_string($sourceConfig['color'] ?? null)
                        ? $sourceConfig['color'] : null;
                @endphp
                <tr>
                    <td class="medbay-reagent">
                        <a href="{{ route('reagents.show', $reagent) }}">{{ $reagent->name }}</a>
                        <small>{{ $reagent->category?->name ?? 'Реагент' }}</small>
                    </td>
                    <td>
                        @foreach($row['heals'] as $heal)
                            <div class="medbay-heal">{{ $heal['label'] }}: {{ rtrim(rtrim(number_format($heal['amount'], 3, ',', ''), '0'), ',') }}</div>
                        @endforeach
                    </td>
                    <td class="medbay-number">
                        @foreach($row['heals'] as $heal)
                            <div>{{ rtrim(rtrim(number_format($heal['perUnit'], 3, ',', ''), '0'), ',') }} <small>{{ $heal['label'] }}</small></div>
                        @endforeach
                    </td>
                    <td class="medbay-number">
                        @foreach($row['heals'] as $heal)
                            <div>{{ rtrim(rtrim(number_format($heal['perSecond'], 3, ',', ''), '0'), ',') }} /сек <small>{{ $heal['label'] }}</small></div>
                        @endforeach
                        <small>цикл ≈ 1 сек.</small>
                    </td>
                    <td class="medbay-number">
                        @if(is_numeric($row['overdose']))<div>ОД: {{ $row['overdose'] }}</div>@endif
                        @if(is_numeric($row['criticalOverdose']))<div>Крит.: {{ $row['criticalOverdose'] }}</div>@endif
                        @if(!is_numeric($row['overdose']) && !is_numeric($row['criticalOverdose']))—@endif
                    </td>
                    <td>{{ $availability ?: ($obtain ?: '—') }}</td>
                    <td>
                        <span class="medbay-source" @if($rowSourceColor && preg_match('/^#[0-9a-fA-F]{6}$/', $rowSourceColor)) style="--source-color: {{ $rowSourceColor }}" @endif>
                            {{ $rowSourceName }}
                        </span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="medbay-empty">По выбранным фильтрам лечебные реагенты не найдены.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="medbay-pagination">
    <span>Найдено: {{ $total }}</span>
    {{ $reagents->links() }}
</div>
@endsection
