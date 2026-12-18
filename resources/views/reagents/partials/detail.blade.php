<section class="hero">
    <a href="{{ route(request()->query('context') === 'botany' ? 'tools.botany' : 'reagents.index') }}">← {{ request()->query('context') === 'botany' ? 'Ботаника' : 'Все химикаты' }}</a>
    <div class="eyebrow" style="margin-top:25px">{{ $reagent->category->name }} // #{{ $reagent->id }}</div>
    <h1 class="item-name">{{ $reagent->name }}</h1>
    <p class="muted">
        @if($reagent->upstream_id)
            Источник: {{ $reagent->source_fork }} / {{ $reagent->upstream_id }}
        @else
            Автор: {{ $reagent->user->name }} · Статус: {{ $reagent->status }}
        @endif
    </p>
</section>
<div class="actions">
    @if(auth()->check() && auth()->user()->role !== 'guest')
        @if($reagent->status === 'published')
            <form method="POST" action="{{ route('favorites.toggle', ['reagent', $reagent->id]) }}">
                @csrf
                <button class="button button-outline" type="submit">☆ В избранное / убрать</button>
            </form>
        @endif
    @endif
    @if(request()->query('context') !== 'botany')<a class="button button-outline" href="{{ route('reactions.index', ['reagent' => $reagent->id]) }}">Калькулятор →</a>@endif
</div>
@include('reagents.partials.fork-changes', ['changes' => \App\Support\ReagentCatalog::forkChanges($reagent, $reactionIndex, $selectedSource), 'compact' => false])
<p class="muted">Назначение: {{ implode(' · ', \App\Support\ReagentClassifier::classify($reagent)) }}. {{ \App\Support\ReagentCatalog::recipeLabel($reagent, $reactionIndex) }}.</p>
<section class="panel">
    <h2>Описание и действие</h2>
    <p class="detail-body">{{ $reagent->description ?: 'Описание отсутствует в источнике.' }}</p>
    @php($fx = \App\Support\ReagentEffectPresenter::forReagent($reagent))
    @if($fx['total'] > 0 || !empty($reagent->extra_data['plantEffects']) || !empty($reagent->extra_data['effectTags']))
        <div class="eyebrow">ЭФФЕКТЫ / ДЕЙСТВИЕ</div>
@foreach($fx['sections'] as $fxSection)
<h3 class="effect-section-title">{{ $fxSection['title'] }}</h3>
<ul class="reagent-effects-detail effect-section-{{ $fxSection['key'] }}">
@foreach($fxSection['items'] as $fxItem)
<li class="effect-{{ $fxItem['tone'] }}">
    @if($fxItem['pathLabel'] && $fxSection['key'] !== 'unknown')<small class="muted">{{ $fxItem['pathLabel'] }}</small><br>@endif{{ $fxSection['key'] === 'unknown' ? $fxItem['raw'] : $fxItem['text'] }}@if($fxItem['chance']) <small class="muted">· {{ $fxItem['chance'] }}</small>@endif
    @if($fxItem['conditions'])<br><small class="muted">Условие: {{ implode('; ', $fxItem['conditions']) }}</small>@endif
</li>
@endforeach
</ul>
@endforeach
@if(!empty($reagent->extra_data['plantEffects']))
    @include('reagents.partials.effect-chips', ['chips' => \App\Support\ReagentEffectPresenter::plantEffects($reagent), 'heading' => 'ЭФФЕКТЫ НА РАСТЕНИЯ', 'limit' => PHP_INT_MAX, 'emptyMessage' => 'Нет распознанных эффектов на растения.'])
@endif
@if(!empty($reagent->extra_data['effectTags']))
    <p>
        <strong>Категории эффектов:</strong>
        {{ implode(', ', array_map(fn ($v) => is_string($v) ? str_replace(['_', '-'], ' ', $v) : '', $reagent->extra_data['effectTags'])) }}
    </p>
@endif
@endif
@if($reagent->extra_data['physicalDesc'] ?? null)
    <div class="eyebrow">ФИЗИЧЕСКОЕ ОПИСАНИЕ</div>
    <p class="detail-body">{{ $reagent->extra_data['physicalDesc'] }}</p>
@endif
@if($reagent->color)
    <div class="reagent-color-detail">
        <span class="reagent-color-swatch reagent-color-swatch-large" style="--reagent-color: {{ preg_match('/^#[0-9a-fA-F]{6}$/', $reagent->color) ? $reagent->color : '#777777' }}"></span>
        <div>
            <strong>Цвет реагента: {{ \App\Support\GameDataPresenter::colorName($reagent->color) ?? 'не определён' }}</strong>
            <div class="muted">{{ $reagent->color }} — визуальный цвет из прототипа игры.</div>
        </div>
    </div>
@endif
@if($reagent->extra_data)
<div class="eyebrow">ИГРОВЫЕ СВОЙСТВА</div>
<dl class="chem-properties">
@foreach($reagent->extra_data as $key => $value)
    @if(!in_array($key, ['verifiedMechanics', 'plantEffects', 'effectTags', 'physicalDesc'], true) && $value !== null && $value !== '' && $value !== [])
        <div>
            <dt>{{ \App\Support\GameDataPresenter::label((string) $key) }}</dt>
            <dd>{{ \App\Support\GameDataPresenter::readableValue($value) }}</dd>
        </div>
    @endif
@endforeach
</dl>
@endif</section>
<section class="panel"><div class="section-heading"><h2>Синтез и различия форков</h2></div>
@forelse($cardRecipes['reactions'] as $reaction)
    <h3>{{ $reaction->name }}</h3>
    <p class="muted">{{ $reaction->description }} · {{ $reaction->source_fork ?? 'Источник не указан' }}</p>
    @php($forkState = $selectedSource ? ($reaction->fork_status[$selectedSource] ?? null) : null)
    @if($forkState === 'modified')
        <p class="tag">РЕЦЕПТ ИЗМЕНЁН В {{ strtoupper($selectedSource) }}</p>
        @if($reaction->fork_notes[$selectedSource] ?? null)
            <p>{{ \App\Support\GameDataPresenter::readableValue($reaction->fork_notes[$selectedSource]) }}</p>
        @endif
    @elseif($forkState === 'blocked')
        <p class="tag">РЕЦЕПТ НЕДОСТУПЕН В ЭТОМ ФОРКЕ</p>
    @endif
    <p class="muted">Выход: {{ $reaction->product_amount }} ед.</p>
    <ul class="list">
        @foreach((array) $reaction->ingredients as $id => $amount)
            <li>{{ $ingredientNames[$id] ?? 'Неизвестный реагент' }} — {{ $amount }} ед.</li>
        @endforeach
        @foreach((array) data_get($reaction->extra_data, 'catalysts', []) as $id => $amount)
            <li>
                {{ $ingredientNames[$id] ?? 'Неизвестный реагент' }} — {{ $amount }} ед. <span class="tag">КАТАЛИЗАТОР</span>
            </li>
        @endforeach
    </ul>
    @if(data_get($reaction->extra_data, 'minTemp') !== null)
        <p class="muted">Мин. температура: {{ data_get($reaction->extra_data, 'minTemp') }} K</p>
    @endif
    @if(data_get($reaction->extra_data, 'maxTemp') !== null)
        <p class="muted">Макс. температура: {{ data_get($reaction->extra_data, 'maxTemp') }} K</p>
    @endif
    @if(data_get($reaction->extra_data, 'mixer'))
        <p class="muted">Миксер: {{ implode(', ', (array) data_get($reaction->extra_data, 'mixer')) }}</p>
    @endif
@empty
    @if(!$cardRecipes['show_legacy'])
        <p class="muted">В импортированном источнике нет данных о рецепте этого реагента.</p>
    @endif
@endforelse
@if($cardRecipes['show_legacy'])
    <details><summary>Дополнительный рецепт из исходного экспорта</summary>
    <p class="muted">Применимость к выбранному форку не подтверждена.</p>
    <ul class="list">
        @foreach(($reagent->recipe_data['reactants'] ?? []) as $protoId => $reactant)
            <li>
                {{ $recipeIngredientNames[$protoId] ?? $protoId }} —
                {{ is_array($reactant) ? ($reactant['amount'] ?? 1) : $reactant }} ед.@if(is_array($reactant) && !empty($reactant['catalyst'])) <span class="tag">КАТАЛИЗАТОР</span>@endif
            </li>
        @endforeach
    </ul>
    @if(isset($reagent->recipe_data['minTemp']))
        <p class="muted">Мин. температура: {{ $reagent->recipe_data['minTemp'] }} K</p>
    @endif
    @if(isset($reagent->recipe_data['maxTemp']))
        <p class="muted">Макс. температура: {{ $reagent->recipe_data['maxTemp'] }} K</p>
    @endif
    @if(!empty($reagent->recipe_data['mixer']))
        <p class="muted">Миксер: {{ implode(', ', $reagent->recipe_data['mixer']) }}</p>
    @endif
    </details>
@endif
@if($synthesisTree['rows'] !== [])
    <details class="reagent-synthesis">
        <summary><strong>Базовое дерево синтеза</strong> · раскрыть</summary>
        <p class="muted">Источник: {{ config('game_sources', [])[$treeSource]['name'] ?? ($treeSource ?: 'не указан') }}. Количество на одну реакцию родителя; катализаторы не расходуются. До 5 уровней.</p>
        @php($stateLabels = ['cycle' => 'Цикл', 'limit' => 'Предел глубины', 'obtainable' => 'Доступен из игрового источника', 'missing' => 'Рецепт не найден', 'modified' => 'Изменён в форке; точная версия неизвестна', 'unavailable' => 'Неполные данные'])
        <ul class="list">
        @foreach($synthesisTree['rows'] as $node)
            <li style="margin-inline-start:{{ $node['depth'] * 0.65 }}rem;overflow-wrap:anywhere">
                <strong>{{ $node['name'] }}</strong>
                @if($node['amount'] !== null) — {{ $node['amount'] }} ед.@endif
                @if($node['role'] === 'catalyst') <span class="tag">КАТАЛИЗАТОР</span>@endif
                <small class="muted"> · {{ $node['kind'] === 'recipe' ? ('Реакция, выход '.$node['recipe']['yield'].' ед.') : ($stateLabels[$node['kind']] ?? 'Нет данных') }}</small>
            </li>
        @endforeach
        </ul>
        @if($synthesisTree['truncated'])
            <p class="notice">Достигнут предел размера дерева. Часть ветвей не показана.</p>
        @endif
        <a href="{{ route('tools.trees', ['reagent' => $reagent->id]) }}">Открыть полное дерево и варианты рецепта →</a>
    </details>
@endif
</section>
<section class="panel">
    <h2>Комментарии // {{ $reagent->comments->count() }}</h2>
    @foreach($reagent->comments as $comment)
        <div class="comment">
            <small>{{ $comment->user->name }} · {{ $comment->created_at->format('d.m.Y H:i') }}</small>
            <p>{{ $comment->content }}</p>
        </div>
    @endforeach
    @if($reagent->status === 'published')
        @if(auth()->check() && auth()->user()->role !== 'guest')
            <form method="POST" action="{{ route('comments.store') }}">
                @csrf
                <input type="hidden" name="type" value="reagent"><input type="hidden" name="id" value="{{ $reagent->id }}">
                <label>
                    Ваш комментарий
                    <textarea name="content" required maxlength="2000"></textarea>
                </label>
                <button class="button" type="submit">Отправить →</button>
            </form>
        @else
            <p class="muted">Комментарии доступны зарегистрированным пользователям.</p>
        @endif
    @endif
</section>
