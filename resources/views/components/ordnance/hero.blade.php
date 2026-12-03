<section class="hero compact-hero ord-hero">
    <div class="eyebrow">[08] // ВЗРЫВНОЕ ДЕЛО — SPACE STORIES / MARINE CORPS CORE</div>
    <h1>Взрывное дело<span class="accent">_</span></h1>
    <p class="muted">Игровой калькулятор боеприпасов: мощность, спад и радиус волны, осколки, огонь, урон и поверхность смесей. Формулы взяты из кода игрового форка; это не реальные химические рецептуры.</p>
    <div class="ord-module-actions">
        <a class="button button-outline" href="{{ route('tools.ordnance.recipes') }}">Каталог рецептов ↗</a>
        @auth
            <span class="muted">Сохраняйте свои игровые составы в общий каталог или приватно.</span>
        @else
            <span class="muted">Для публикации и личных рецептов требуется вход.</span>
        @endauth
    </div>
</section>
