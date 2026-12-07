<section class="hero compact-hero">
    <div class="eyebrow">[09] // ORDNANCE LAB</div>
    <h1>Взрывчатка<span class="accent">_</span></h1>
    <p class="lead">Реагенты и рецепты, связанные с пиротехникой, для выбранного игрового форка.</p>
</section>
<div class="tool-callout">
    <strong>Границы расчёта</strong>
    <span>Здесь работает планировщик синтеза: он раскладывает выбранный реагент по рецептам до базовых ингредиентов. Симулятор мощности взрыва, радиуса, осколков и урона требует отдельной ordnance-модели игры, которой нет в импортированных таблицах химии.</span>
</div>
<form id="ordnance-form" class="panel form-panel" method="GET">
    <label>
        ВЗРЫВЧАТЫЙ РЕАГЕНТ
        <select name="reagent" required>
            <option value="">Выбери продукт…</option>
            @foreach($reagents as $reagent)
                <option value="{{ $reagent->id }}" @selected(($selected?->id) === $reagent->id)>{{ $reagent->name }}</option>
            @endforeach
        </select>
    </label>
    <label>
        ТРЕБУЕМОЕ КОЛИЧЕСТВО<input type="number" name="amount" min="0.01" max="100000" step="0.01" value="{{ $amount ?? 1 }}" required>
    </label>
    <button class="button" type="submit">Рассчитать материалы →</button>
</form>
<div id="ordnance-results">
    @if($selected)
        <div class="section-heading">
            <h2>План для {{ $selected->name }}</h2>
            <span class="muted">Объём: {{ $amount }}</span>
        </div>
        <div class="panel">
            <div class="eyebrow">BASE INGREDIENTS</div>
            <ul class="list">
                @foreach($plan as $name => $quantity)
                    <li>
                        <strong>{{ $name }}</strong>
                        <span class="muted"> — {{ number_format($quantity, 3, '.', '') }} ед.</span>
                    </li>
                @endforeach
            </ul>
        </div>
        @if($steps)
            <div class="panel">
                <div class="eyebrow">REACTION STEPS</div>
                @foreach($steps as $i => $step)
                    <div class="tree-node" style="--depth:0">
                        <span class="tree-depth">{{ $i + 1 }}</span>
                        <strong>{{ $step['product'] }}</strong>
                        <span class="muted">{{ $step['recipe'] }} · нужно {{ number_format($step['needed'], 3, '.', '') }} ед.</span>
                    </div>
                @endforeach
            </div>
        @endif
@endif</div>
<div class="section-heading">
    <h2>Реагенты источника</h2>
</div>
<div class="grid">
    @forelse($reagents as $reagent)
        <a class="card" href="{{ route('reagents.show', $reagent) }}">
            <div class="card-top">
                <span class="tag">{{ $reagent->category?->name ?? 'Химикат' }}</span>
                <span class="color-dot" style="background:{{ $reagent->color ?: '#c2410c' }}"></span>
            </div>
            <h3>{{ $reagent->name }} ↗</h3>
            <p>{{ Str::limit($reagent->description, 140) }}</p>
        </a>
    @empty
        <div class="panel empty-state">
            <h3>Взрывчатые реагенты не найдены</h3>
            <p>В текущем форке нет распознанных пиротехнических категорий или названий. Попробуй выбрать Space Stories/RMC14 или общий каталог.</p>
        </div>
    @endforelse
</div>
