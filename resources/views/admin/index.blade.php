@extends('layouts.app')
@section('title', 'Модерация')
@section('content')
<section class="hero">
    <div class="eyebrow">ADMIN // КОНТРОЛЬ ДОСТУПА</div>
    <h1>Панель модерации_</h1>
    <p class="lead">Все разделы панели свёрнуты по умолчанию. Откройте нужный раздел для просмотра.</p>
</section>

<details class="panel admin-section">
    <summary class="admin-section__summary">
        <strong>Билды на модерации</strong>
        <span class="tag">{{ $pendingLoadouts->count() }}</span>
    </summary>
    <ul class="list">
        @forelse($pendingLoadouts as $item)
            <li>
                <div class="section-heading">
                    <div>
                        <strong>{{ $item->name }}</strong>
                        <span class="muted"> · {{ $item->user->name }}</span>
                    </div>
                    <div class="actions">
                        <a href="{{ route('loadouts.show', $item) }}">Просмотр ↗</a> ·
                        <a href="{{ route('my.loadouts.edit', $item) }}">Изменить</a>
                        <form method="POST" action="{{ route('admin.loadouts.approve', $item) }}">@csrf
                            <button class="button button-small" type="submit">Одобрить</button>
                        </form>
                        <form method="POST" action="{{ route('admin.loadouts.reject', $item) }}">@csrf
                            <button class="button button-small button-danger" type="submit">Отклонить</button>
                        </form>
                    </div>
                </div>
                <p class="muted">{{ $item->description }}</p>
            </li>
        @empty
            <li class="muted">Нет заявок.</li>
        @endforelse
    </ul>
</details>

<details class="panel admin-section">
    <summary class="admin-section__summary">
        <strong>Все общие составы взрывчатки</strong>
        <span class="tag">{{ $ordnanceRecipes->count() }}</span>
    </summary>
    <p class="muted">Показаны все опубликованные рецепты и их полные составы. Приватные рецепты владельцев здесь не раскрываются.</p>
    <div class="admin-ordnance-recipes">
        @forelse($ordnanceRecipes as $recipe)
            @php
                $payload = $recipe->payload ?? [];
                $mix = $payload['mix'] ?? [];
                $casingNames = [
                    'RMC80mmMortarCameraWarhead' => 'Камера-боеголовка миномёта 80 мм',
                    'RMC80mmMortarShell' => 'Миномётный снаряд 80 мм',
                    'RMC80mmMortarWarhead' => 'Боеголовка миномёта 80 мм',
                    'RMC88mmRocketTube' => 'Труба ракеты 88 мм',
                    'RMC88mmRocketWarhead' => 'Боеголовка ракеты 88 мм',
                    'RMCC4PlasticCasing' => 'Пластид C4',
                    'RMCCasingBase' => 'Базовый корпус',
                    'RMCM15GrenadeCasing' => 'Граната M15',
                    'RMCM20MineCasing' => 'Мина M20',
                    'RMCM40GrenadeCasing' => 'Граната M40',
                ];
            @endphp
            <article class="admin-ordnance-recipe">
                <div class="section-heading">
                    <div>
                        <strong>{{ $recipe->title }}</strong>
                        <span class="muted"> · {{ $recipe->user?->name ?? 'Удалённый пользователь' }} · {{ $recipe->created_at->format('d.m.Y H:i') }}</span>
                    </div>
                    <div class="actions">
                        <span class="tag">★ {{ $recipe->ratings_count ? number_format((float) $recipe->ratings_avg_rating, 2, ',', ' ') : '—' }} ({{ $recipe->ratings_count }})</span>
                        <a href="{{ route('tools.ordnance', ['recipe' => $recipe->id]) }}">Открыть ↗</a>
                        <form method="POST" action="{{ route('tools.ordnance.recipes.destroy', $recipe) }}" onsubmit="return confirm('Удалить этот общий рецепт?')">
                            @csrf
                            @method('DELETE')
                            <button class="button button-small button-danger" type="submit">Удалить</button>
                        </form>
                    </div>
                </div>
                @if($recipe->description)<p class="muted">{{ $recipe->description }}</p>@endif
                <p class="muted">
                    Корпус: <strong>{{ $casingNames[$payload['casing'] ?? ''] ?? ($payload['casing'] ?? '—') }}</strong>
                    · Гаситель: <strong>{{ !empty($payload['damp']) ? 'Да' : 'Нет' }}</strong>
                    · Реагентов: <strong>{{ count($mix) }}</strong>
                </p>
                <div class="admin-ordnance-recipe__mix">
                    @forelse($mix as $id => $amount)
                        <span>{{ $ordnanceNames[$id] ?? $id }} <b>{{ number_format((float) $amount, 3, ',', ' ') }}</b></span>
                    @empty
                        <span class="muted">Состав отсутствует.</span>
                    @endforelse
                </div>
            </article>
        @empty
            <p class="muted">Общих рецептов пока нет.</p>
        @endforelse
    </div>
</details>

<details class="panel admin-section">
    <summary class="admin-section__summary">
        <strong>Популярность реагентов Ordnance</strong>
        <span class="tag">{{ $ordnanceReagents->count() }}</span>
    </summary>
    <p class="muted">Порядок в поиске: ручной приоритет администратора → количество выборов → открытия карточек. Приоритет можно задать от −1000 до 1000.</p>
    <div class="ord-admin-popularity">
        <table class="ord-table">
            <thead><tr><th>Реагент</th><th>Выборы</th><th>Открытия</th><th>Приоритет</th><th></th></tr></thead>
            <tbody>
            @foreach($ordnanceReagents as $reagent)
                <tr>
                    <td>
                        <strong>{{ $reagent->name }}</strong>
                        <small class="muted admin-reagent-id">{{ $reagent->id }}</small>
                    </td>
                    <td>{{ number_format($reagent->selections) }}</td>
                    <td>{{ number_format($reagent->clicks) }}</td>
                    <td>
                        <form method="POST" action="{{ route('admin.ordnance-reagents.priority', $reagent->id) }}" class="actions">
                            @csrf
                            <input type="number" name="admin_priority" min="-1000" max="1000" value="{{ $reagent->admin_priority }}" aria-label="Приоритет {{ $reagent->name }}">
                            <button class="button button-small" type="submit">Сохранить</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</details>

<details class="panel admin-section">
    <summary class="admin-section__summary">
        <strong>Пользователи</strong>
        <span class="tag">{{ $users->count() }}</span>
    </summary>
    <ul class="list">
        @foreach($users as $user)
            <li class="section-heading">
                <div>{{ $user->name }} <span class="muted">{{ $user->email }} · {{ $user->role }}</span></div>
                @if($user->id !== auth()->id())
                    <form class="actions" method="POST" action="{{ route('admin.users.role', $user) }}">@csrf
                        <select name="role" aria-label="Роль пользователя {{ $user->name }}">
                            <option value="user" @selected($user->role === 'user')>Пользователь</option>
                            <option value="admin" @selected($user->role === 'admin')>Администратор</option>
                        </select>
                        <button class="button button-small" type="submit">Сохранить</button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>
</details>
@endsection
