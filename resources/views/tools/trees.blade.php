@extends('layouts.app')
@section('title', 'Деревья синтеза')
@section('content')
<section class="hero compact-hero">
    <div class="eyebrow">[07] // REACTION GRAPH</div>
    <h1>Деревья синтеза<span class="accent">_</span></h1>
    <p class="lead">Игровые цепочки SS14: до пяти уровней зависимостей и 250 узлов. Повторяющиеся компоненты показаны в каждой ветви; циклы не разворачиваются бесконечно.</p>
</section>
<form method="GET" action="{{ route('tools.trees') }}" class="panel form-panel">
    <x-reagent-search-select name="reagent" label="ЦЕЛЕВОЙ РЕАГЕНТ" :reagents="$reagents" :selected="$selected" placeholder="Поиск по названию, категории или форку…"/>
    <button class="button" type="submit">Построить дерево</button>
</form>
@if($selected)
    <div class="tree-root">
        <span class="eyebrow">TARGET</span><h2>{{ $selected->name }}</h2>
        <span class="muted">Источник дерева: {{ (config('game_sources', [])[$treeSource]['name'] ?? ($treeSource ?: 'не указан')) }}</span>
    </div>
    @if($recipeUnavailable)
        <div class="notice" role="status">Указанный рецепт недоступен для текущего выбора. Показан доступный вариант, если он найден.</div>
    @endif
    @if(count($alternatives) > 1)
        <section class="panel form-panel">
            <h2>Варианты рецепта целевого реагента</h2>
            <ul class="list">
                @foreach($alternatives as $option)
                    <li>
                        @if($option['id'] === ($chosen['id'] ?? null))<strong>{{ $option['name'] }}</strong> · текущий
                        @else<a href="{{ route('tools.trees', ['reagent' => $selected->id, 'recipe' => $option['id']]) }}">{{ $option['name'] }} →</a>@endif
                        <span class="muted"> · {{ $option['source'] ?? 'источник не указан' }}</span>
                        @if($option['state'] === 'modified')
                            <span class="tag">ИЗМЕНЁН В ФОРКЕ</span>
                        @elseif($option['state'] !== 'available')
                            <span class="tag">НЕПОЛНЫЕ ДАННЫЕ</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    <p class="muted">Количество у дочернего узла относится к одной реакции родителя, а не ко всему дереву. Катализаторы отмечены отдельно. Для вложенных узлов выбирается первый доступный рецепт.</p>
    @php($stateLabels = ['cycle' => 'Циклическая зависимость — ветвь остановлена', 'limit' => 'Достигнут предел глубины', 'obtainable' => 'Есть признаки доступности из игрового источника', 'missing' => 'Опубликованный рецепт не найден', 'modified' => 'Рецепт изменён в форке; точная версия не импортирована', 'unavailable' => 'Рецепт неполный или содержит недоступные компоненты'])
    <div class="tree-list">
        @foreach($tree as $node)
            <div class="tree-node" style="--depth:{{ $node['depth'] }}">
                <span class="tree-depth">L{{ $node['depth'] }}</span>
                <strong>{{ $node['name'] }}</strong>
                @if($node['amount'] !== null)<span>{{ $node['amount'] }} ед.</span>@endif
                @if($node['role'] === 'catalyst')<span class="tag">КАТАЛИЗАТОР</span>@endif
                @if($node['kind'] === 'recipe')
                    <span class="muted">{{ $node['recipe']['name'] }} · {{ $node['recipe']['source'] ?? 'источник не указан' }}</span>
                    @if($node['alternatives'] > 1)<span class="tag">РЕЦЕПТОВ: {{ $node['alternatives'] }}</span>@endif
                @else
                    <span class="muted">{{ $stateLabels[$node['kind']] ?? 'Нет данных' }}</span>
                @endif
            </div>
        @endforeach
    </div>
    @if($truncated)
        <p class="notice" role="status">Достигнут предел количества узлов. Часть ветвей не показана.</p>
    @endif
@endif
@endsection
