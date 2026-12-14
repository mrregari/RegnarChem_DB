<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Каталог') // Regnar Co.</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="icon" href="{{ asset('favicon.ico') }}">
</head>
<body>
    <header class="site-header">
        <nav class="shell navigation" aria-label="Основная навигация">
            <a class="brand" href="{{ route('home') }}">
                <span class="brand-mark"><img src="{{ asset('logo.png') }}" alt="Regnar Co." ></span>
                <span class="brand-light">Regnar Co.</span>
            </a>
            <div class="nav-links">
                <a href="{{ route('reagents.index') }}" @if(request()->routeIs('reagents.*', 'home')) aria-current="page" @endif>Химикаты</a>
                <!-- <a href="{{ route('reactions.index') }}" @if(request()->routeIs('reactions.*')) aria-current="page" @endif>Калькулятор</a> -->
                <a href="{{ route('loadouts.index') }}" @if(request()->routeIs('loadouts.*')) aria-current="page" @endif>Билды</a>
                <a href="{{ route('equipment-items.index') }}" @if(request()->routeIs('equipment-items.*')) aria-current="page" @endif>Предметы</a>
                <!-- <a href="{{ route('tools.botany') }}" @if(request()->routeIs('tools.botany')) aria-current="page" @endif>Ботаника</a> -->
                <!-- <a href="{{ route('tools.medbay') }}" @if(request()->routeIs('tools.medbay')) aria-current="page" @endif>Медбей</a> -->
                <a href="{{ route('tools.maps') }}" @if(request()->routeIs('tools.maps')) aria-current="page" @endif>Карты</a>
                <!-- <a href="{{ route('tools.trees') }}" @if(request()->routeIs('tools.trees')) aria-current="page" @endif>Синтез</a> -->
                <!-- <a href="{{ route('tools.antag') }}" @if(request()->routeIs('tools.antag')) aria-current="page" @endif>Антагонист</a> -->
                <a href="{{ route('tools.mixture') }}" @if(request()->routeIs('tools.mixture')) aria-current="page" @endif>Сборщик смесей</a>
                <a href="{{ route('tools.ordnance') }}" @if(request()->routeIs('tools.ordnance')) aria-current="page" @endif>Взрывчатка</a>
                @auth
                    @if(in_array(auth()->user()->role, ['user', 'admin'], true))
                        <a href="{{ route('favorites.index') }}">Избранное</a> <a href="{{ route('my.index') }}">Мои записи</a>
                    @endif
                    @if(auth()->user()->isAdmin()) <a href="{{ route('admin.index') }}">Модерация</a> @endif
                @endauth
            </div>
            <div class="nav-account">
                @auth
                    <span class="account-name">{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="link-button" type="submit">Выход ↗</button>
                    </form>
                @else
                    <a href="{{ route('login') }}">Вход</a>
                    <a class="button button-small" href="{{ route('register') }}">Регистрация</a>
                @endauth
            </div>
        </nav>
    </header>
    <main class="shell main-content">
        <div class="system-line">
            <span>● СИСТЕМА ОНЛАЙН</span>
            <span>ДОСТУП // {{ auth()->user()?->role ?? 'guest' }}</span>
        </div>
        @if(!empty($dataNotice))
            <div class="notice data-notice" role="status">⟳ {{ $dataNotice }}</div>
        @endif
        @if(session('success')) <div class="notice" role="status">✓ {{ session('success') }}</div> @endif
        @if($errors->any())
            <div class="notice notice-error" role="alert">{{ $errors->first() }}</div>
        @endif
        <div class="app-layout">
            <section class="page-content">@yield('content')</section>
            @if(in_array(request()->route()?->getName(), [ 'home', 'reagents.index', 'reagents.show', 'reactions.index', 'reactions.create', 'tools.mixture', 'tools.trees', 'tools.botany', 'tools.medbay', 'loadouts.index', 'loadouts.show', 'loadouts.create', 'equipment-items.index', ], true))
                <aside class="source-sidebar" aria-label="Выбор игрового форка">
                    <div class="sidebar-kicker">SOURCE CONTROL // 01</div>
                    <h2>Игровой форк</h2>
                    <p class="sidebar-copy">
                        Фильтр отдельно для раздела: {{ $sourceContextLabel }}.
                    </p>
                    <form action="{{ route('source.update', [], false) }}" method="POST" class="source-picker">
                        @csrf
                        <input type="hidden" name="context" value="{{ $context }}">
                        <input type="hidden" name="return_route" value="{{ request()->route()?->getName() }}">
                        <label for="source-select">Текущий источник</label>
                        <select id="source-select" name="source" onchange="this.form.submit()">
                            <option value="all" @selected(!$selectedSource)>Все форки / общий каталог</option>
                            @foreach($sources as $source)
                                <option value="{{ $source['key'] }}" @selected($selectedSource === $source['key'])>{{ $source['label'] }} ({{ $source['count'] ?? $source['reagents'] }})</option>
                            @endforeach
                        </select>
                        <button class="button button-small" type="submit" data-select-fallback>Применить форк</button>
                    </form>
                    <div class="selected-fork-card" style="--fork-color: {{ $sources->firstWhere('key', $selectedSource)['color'] ?? '#a6e073' }}">
                        <span class="fork-indicator"></span>
                        <strong>{{ $selectedSourceLabel ?? 'Все игровые форки' }}</strong>
                        @if($selectedSource)
                            <span>{{ number_format($sources->firstWhere('key', $selectedSource)['count'] ?? 0) }} собственных записей</span>
                            @if($context === 'chemistry')
                                <span>{{ number_format($sources->firstWhere('key', $selectedSource)['reactions'] ?? 0) }} реакций</span>
                            @endif
                        @else
                            <span>Объединённая база</span>
                            <span>Общий поиск по источникам</span>
                        @endif
                    </div>
                    <div class="sidebar-tools">
                        <div class="sidebar-kicker">TOOLS // 02</div>
                        <a href="{{ route('reagents.index') }}">◈ Каталог химикатов</a>
                        <a href="{{ route('reactions.index') }}">⚗ Калькулятор рецептов</a>
                        <a href="{{ route('equipment-items.index') }}">▣ Каталог брони и оружия</a>
                        <a href="{{ route('loadouts.index') }}">⌘ Сохранённые билды</a>
                        <a href="{{ route('tools.trees') }}">⌘ Цепочки синтеза</a>
                        <a href="{{ route('tools.botany') }}">♧ Ботаника</a>
                        <a href="{{ route('tools.medbay') }}">＋ Медбей</a>
                        <!-- <a href="{{ route('tools.antag') }}">☠ Антагонист</a> -->
                        <a href="{{ route('tools.maps') }}">▦ Карты</a>
                        <a href="{{ route('tools.ordnance') }}">◉ Взрывчатка</a>
                    </div>
                    <div class="sidebar-foot">Локальная база · фильтр хранится отдельно для каждой вкладки</div>
                </aside>
            @endif
        </div>
    </main>
    <footer class="site-footer">
        <div class="shell">REGNAR CO. // ТАКТИЧЕСКАЯ БАЗА ДАННЫХ <span>ДАННЫЕ ДЛЯ ОЗНАКОМЛЕНИЯ</span></div>
    </footer>
    @stack('scripts')
</body>
</html>
