@extends('layouts.app')
@section('title', 'Конструктор билда')
@section('content')
<section class="hero">
    <div class="eyebrow">ЗАЯВКА // СНАРЯЖЕНИЕ</div>
    <h1>Конструктор билдов</h1>
    <p class="lead">Соберите комплект из реальных прототипов игры. Поиск учитывает выбранный справа форк; в карточке предмета видны ID прототипа и источник.</p>
    <div class="stats-row">
        <span class="tag">Каталог: {{ number_format($equipmentCount) }} предметов</span>
        <span class="tag">До 20 позиций</span>
        <span class="tag">SS14 YAML</span>
    </div>
</section>
<form class="panel form-panel" action="{{ route('loadouts.store') }}" method="POST" id="loadout-form" data-search-url="{{ route('equipment-items.search') }}">
    @csrf
    <label>
        Название билда
        <input name="name" value="{{ old('name') }}" required maxlength="255" placeholder="Например: Линейный стрелок">
    </label>
    <label>
        Роль / специализация
        <input name="role" value="{{ old('role') }}" placeholder="Стрелок, медик, инженер..." required maxlength="100">
    </label>
    <label>
        Категория
        <select name="category_id" required>
            <option value="">Выберите категорию</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
    </label>
    <label>
        Описание и тактика
        <textarea name="description" maxlength="5000" placeholder="Назначение комплекта, сильные стороны, ограничения...">{{ old('description') }}</textarea>
    </label>

    <div class="section-heading">
        <h2>Комплектация</h2>
        <span class="muted">Выбирай из каталога</span>
    </div>
    <p class="muted">
        Сначала найди предмет по названию или Prototype ID, выбери его, затем укажи слот и количество. Если каталог ещё не импортирован, запусти
        <code>php artisan equipment:sync</code>.
    </p>
    <div id="loadout-slots" class="loadout-slot-list">
        @for($index = 0; $index < 6; $index++)
            <div class="panel loadout-slot" data-slot-index="{{ $index }}">
                <div class="eyebrow">ПОЗИЦИЯ {{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</div>
                <label>Поиск предмета
                    <input type="search" class="equipment-search" autocomplete="off" placeholder="Начни вводить название или ID…" maxlength="100">
                </label>
                <label>Категория каталога
                    <select class="equipment-category"><option value="">Все категории</option><option value="armor">Броня / одежда</option><option value="weapon">Оружие</option><option value="melee">Ближний бой</option><option value="ammo">Боеприпасы</option><option value="grenade">Гранаты</option><option value="explosive">Взрывчатка</option><option value="medical">Медицина</option><option value="storage">Хранение</option><option value="tool">Инструменты</option><option value="shield">Щиты</option><option value="implant">Импланты</option><option value="equipment">Прочее</option></select>
                </label>
                <div class="equipment-results" role="listbox" aria-label="Результаты поиска"></div>
                <div class="equipment-selected muted">Предмет не выбран</div>
                <input type="hidden" name="items[{{ $index }}][equipment_item_id]" class="equipment-item-id">
                <input type="hidden" name="items[{{ $index }}][item_name]" class="equipment-item-name">
                <label>Слот комплекта
                    <select name="items[{{ $index }}][slot]" class="equipment-slot"><option value="head">Голова</option><option value="eyes">Глаза</option><option value="mask">Маска</option><option value="outer clothing">Верхняя одежда / броня</option><option value="jumpsuit">Комбинезон</option><option value="back">Спина / рюкзак</option><option value="belt">Пояс</option><option value="gloves">Перчатки</option><option value="shoes">Обувь</option><option value="pocket">Карман</option><option value="weapon">Основное оружие</option><option value="sidearm">Дополнительное оружие</option><option value="ammo">Боеприпасы</option><option value="grenade">Граната</option><option value="utility">Инструмент / другое</option></select>
                </label>
                <div class="form-row">
                    <label>
                        Количество <input name="items[{{ $index }}][quantity]" type="number" min="1" max="100" value="1">
                    </label>
                    <label>Заметка <input name="items[{{ $index }}][notes]" maxlength="1000" placeholder="Опционально"></label>
                </div>
                <button class="button button-outline clear-equipment" type="button">Очистить позицию</button>
            </div>
        @endfor
    </div>
    <div class="form-actions">
        <button class="button button-outline" type="button" id="add-loadout-slot">+ Добавить позицию</button>
        <button class="button" type="submit">Отправить билд на модерацию →</button>
    </div>
</form>

<style>
    .loadout-slot-list {
        display: grid;
        gap: 1rem;
    }
    .loadout-slot {
        border: 1px solid var(--line, #344);
        padding: 1rem;
    }
    .equipment-results {
        display: grid;
        gap: 0.4rem;
        margin: 0.4rem 0;
    }
    .equipment-result {
        display: flex;
        justify-content: space-between;
        gap: 1rem;
        text-align: left;
        padding: 0.7rem;
        border: 1px solid var(--line, #344);
        background: rgba(255, 255, 255, 0.025);
        color: inherit;
        border-radius: 8px;
        cursor: pointer;
    }
    .equipment-result:hover,
    .equipment-result:focus {
        border-color: var(--accent, #a6e073);
    }
    .equipment-result small {
        display: block;
        opacity: 0.7;
        overflow-wrap: anywhere;
    }
    .equipment-selected {
        padding: 0.55rem;
        border-left: 2px solid var(--accent, #a6e073);
        margin: 0.5rem 0;
    }
    .form-row {
        display: grid;
        grid-template-columns: minmax(100px, 0.5fr) minmax(160px, 1.5fr);
        gap: 0.8rem;
    }
    .form-actions {
        display: flex;
        gap: 0.7rem;
        flex-wrap: wrap;
        margin-top: 1rem;
    }
    .equipment-result-category {
        white-space: nowrap;
        font-size: var(--fs-sm);
        opacity: 0.8;
    }
    .loadout-slot[hidden] {
        display: none;
    }
    @media (max-width: 600px) {
        .form-row {
            grid-template-columns: 1fr;
        }
        .equipment-result {
            flex-direction: column;
        }
    }
</style>
@push('scripts')
@vite('resources/js/pages/loadout-create.js')
@endpush
@endsection
