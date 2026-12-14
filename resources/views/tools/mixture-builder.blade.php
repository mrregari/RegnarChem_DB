@extends('layouts.app')
@section('title', 'Сборщик химических смесей — SS14')
@section('content')
<section class="hero compact-hero">
    <div class="eyebrow">[08] // SS14 CHEMISTRY PLANNER</div>
    <h1>Сборщик смесей<span class="accent"></span></h1>
    <p class="lead">Задай состав и пропорции целевой смеси. Сервер построит цепочку реакций по опубликованным рецептам выбранного форка SS14 и рассчитает исходные реагенты для заданного объёма.</p>
</section>
<section class="panel mixture-builder" id="mixture-builder" data-plan-url="{{ route('tools.mixture.plan') }}">
    <div class="section-heading">
        <h2>СОСТАВ ЦЕЛЕВОЙ СМЕСИ</h2>
        <span class="tag">SS14 / CHEMISTRY</span>
    </div>
    <p class="muted">Пропорции относительные: например, 180 : 180 : 40. Итоговые количества будут масштабированы под выбранный объём.</p>
    <div class="mixture-fields">
        <div class="mixture-row mixture-head"><span>РЕАГЕНТ</span><span>ПРОПОРЦИЯ</span><span></span></div>
        <div id="mixture-components"></div>
        <template id="mixture-row-template">
            <div class="mixture-row" data-mixture-row>
                <x-reagent-search-select name="reagent_id" label="Реагент" :reagents="$reagents"/>
                <input type="number" name="ratio" min="0.0001" max="100000" step="any" value="1" required aria-label="Пропорция">
                <button type="button" class="button button-outline button-small mixture-remove" aria-label="Удалить реагент" disabled>×</button>
            </div>
        </template>
        <div class="mixture-actions">
            <button type="button" class="button button-outline" id="mixture-add">＋ Добавить реагент</button>
        </div>
        <div class="mixture-volume">
            <label for="mixture-volume">ИТОГОВЫЙ ОБЪЁМ СМЕСИ</label>
            <div>
                <input id="mixture-volume" type="number" min="0.0001" max="100000" step="any" value="1000">
                <span>ед.</span>
            </div>
        </div>
        <div class="mixture-volume">
            <label for="mixture-dose-volume">ОБЪЁМ ОДНОЙ ИГРОВОЙ ДОЗЫ</label>
            <div>
                <input id="mixture-dose-volume" type="number" min="0.0001" max="100000" step="any" value="10">
                <span>ед.</span>
            </div>
        </div>
        <p class="muted">Размер порции не меняет общий план производства.</p>
        <button type="button" class="button" id="mixture-build">Построить цепочку синтеза</button>
        <p class="muted" id="mixture-status" role="status" aria-live="polite"></p>
    </div>
</section>
<section id="mixture-result" class="mixture-result" hidden>
    <div class="section-heading">
        <h2>ПЛАН ПРОИЗВОДСТВА</h2>
        <span class="tag" id="mixture-total"></span>
    </div>
    <div id="mixture-warnings"></div>
    <div class="panel">
        <h3>Целевой состав</h3>
        <div id="mixture-targets" class="mixture-targets"></div>
    </div>
    <div class="panel"><h3>Состав и действие одной дозы</h3>
        <p class="muted">Оценка игровой механики SS14: количество реагента ÷ скорость первичного метаболизма × действие за цикл. Не учитываются взаимодействия, состояние персонажа, условия и случайные эффекты. Группы показаны отдельно.</p>
        <div id="mixture-dose-result" class="mixture-targets"></div>
        <div id="mixture-dose-summary" class="mixture-base"></div>
    </div>
    <div class="panel"><h3>Дерево реакций</h3><div id="mixture-tree" class="mixture-tree"></div></div>
    <div class="panel">
        <h3>Исходные реагенты</h3>
        <p class="muted">Суммарные количества, которые нужно взять из раздатчиков. Ветки без найденного рецепта сюда не включены.</p>
        <div id="mixture-base" class="mixture-base"></div>
    </div>
    <div class="panel">
        <h3>Катализаторы</h3>
        <p class="muted">Нужны для запуска соответствующих реакций, но не расходуются и не входят в объём готовой смеси.</p>
        <div id="mixture-catalysts" class="mixture-base"></div>
    </div>
    <div class="panel">
        <h3>Исходники для катализаторов</h3>
        <p class="muted">Отдельный расход на получение катализаторов, если их нельзя взять непосредственно из раздатчика.</p>
        <div id="mixture-catalyst-base" class="mixture-base"></div>
    </div>
</section>
@endsection
@push('scripts')
<script src="{{ asset('js/mixture-builder.min.js') }}" defer></script>
@endpush
