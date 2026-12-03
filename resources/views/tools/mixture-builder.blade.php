@extends('layouts.app')
@section('title', 'Сборщик химических смесей — SS14')
@section('content')
<section class="hero compact-hero">
    <div class="eyebrow">[08] // SS14 CHEMISTRY PLANNER</div>
    <h1>Сборщик смесей<span class="accent">_</span></h1>
    <p class="lead">Задай состав и пропорции целевой смеси. Сервер построит цепочку реакций по опубликованным рецептам выбранного форка SS14 и рассчитает исходные реагенты для заданного объёма.</p>
</section>
<section class="panel mixture-builder" id="mixture-builder" data-plan-url="{{ route('tools.mixture.plan') }}">
    <div class="section-heading"><h2>СОСТАВ ЦЕЛЕВОЙ СМЕСИ</h2><span class="tag">SS14 / CHEMISTRY</span></div>
    <p class="muted">Пропорции относительные: например, 180 : 180 : 40. Итоговые количества будут масштабированы под выбранный объём.</p>
    <div class="mixture-fields">
        <div class="mixture-row mixture-head"><span>РЕАГЕНТ</span><span>ПРОПОРЦИЯ</span><span></span></div>
        <div id="mixture-components">
            <div class="mixture-row" data-mixture-row>
                <div class="mixture-reagent"><input type="search" class="mixture-search" placeholder="Поиск реагента…" aria-label="Поиск реагента"><select name="reagent_id" required><option value="">Выбери реагент</option>@foreach($reagents as $reagent)<option value="{{ $reagent->id }}">{{ $reagent->name }}</option>@endforeach</select></div>
                <input type="number" name="ratio" min="0.0001" max="100000" step="any" value="1" required aria-label="Пропорция">
                <button type="button" class="button button-outline button-small mixture-remove" aria-label="Удалить реагент" disabled>×</button>
            </div>
        </div>
        <div class="mixture-actions"><button type="button" class="button button-outline" id="mixture-add">＋ Добавить реагент</button></div>
        <div class="mixture-volume"><label for="mixture-volume">ИТОГОВЫЙ ОБЪЁМ СМЕСИ</label><div><input id="mixture-volume" type="number" min="0.0001" max="100000" step="any" value="1000"><span>ед.</span></div></div>
        <button type="button" class="button" id="mixture-build">Построить цепочку синтеза</button>
        <p class="muted" id="mixture-status" role="status" aria-live="polite"></p>
    </div>
</section>
<section id="mixture-result" class="mixture-result" hidden>
    <div class="section-heading"><h2>ПЛАН ПРОИЗВОДСТВА</h2><span class="tag" id="mixture-total"></span></div>
    <div id="mixture-warnings"></div>
    <div class="panel"><h3>Целевой состав</h3><div id="mixture-targets" class="mixture-targets"></div></div>
    <div class="panel"><h3>Дерево реакций</h3><div id="mixture-tree" class="mixture-tree"></div></div>
    <div class="panel"><h3>Исходные реагенты</h3><p class="muted">Суммарные количества, которые нужно взять из раздатчиков. Ветки без найденного рецепта сюда не включены.</p><div id="mixture-base" class="mixture-base"></div></div>
    <div class="panel"><h3>Катализаторы</h3><p class="muted">Нужны для запуска соответствующих реакций, но не расходуются и не входят в объём готовой смеси.</p><div id="mixture-catalysts" class="mixture-base"></div></div>
    <div class="panel"><h3>Исходники для катализаторов</h3><p class="muted">Отдельный расход на получение катализаторов, если их нельзя взять непосредственно из раздатчика.</p><div id="mixture-catalyst-base" class="mixture-base"></div></div>
</section>
@endsection
@push('scripts')
<script src="{{ asset('js/mixture-builder.js') }}" defer></script>
@endpush
