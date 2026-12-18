@extends('layouts.app')
@section('title', 'Каталог экипировки')
@section('content')
<section class="hero">
    <div class="eyebrow">[04] // ARMORY DATABASE</div>
    <h1>Каталог экипировки</h1>
    <p class="lead">Предметы извлекаются из YAML-прототипов выбранного игрового форка. В карточках доступны Prototype ID, исходный файл и унаследованные компоненты, которые удалось разрешить.</p>
    <div class="stats-row">
        <span class="tag">{{ number_format($totalItems) }} прототипов в выбранном форке</span>
        <span class="tag">{{ $source ? 'Фильтр форка активен' : 'Поиск по всем форкам' }}</span>
    </div>
</section>
<div class="panel">
    <div class="toolbar equipment-toolbar">
        <label>
            Поиск по названию / Prototype ID<input id="catalog-query" type="search" minlength="2" maxlength="100" placeholder="WeaponRifle, броня, граната…">
        </label>
        <label>
            Категория
            <select id="catalog-category">
                <option value="">Все категории</option>
                <option value="armor_head">Броня: голова</option>
                <option value="armor_eyes">Броня: глаза</option>
                <option value="armor_mask">Броня: маски</option>
                <option value="armor_neck">Броня: шея</option>
                <option value="armor_chest">Броня: нагрудник</option>
                <option value="armor_clothing">Броня: одежда / комбинезоны</option>
                <option value="armor_outer">Броня: верхняя одежда</option>
                <option value="armor_belt">Разгрузки и пояса</option>
                <option value="armor_back">Рюкзаки и спинные слоты</option>
                <option value="armor_gloves">Перчатки</option>
                <option value="armor_shoes">Обувь</option>
                <option value="armor_other">Прочая броня</option>
                <option value="weapon">Оружие</option>
                <option value="melee">Ближний бой</option>
                <option value="ammo">Боеприпасы</option>
                <option value="grenade">Гранаты</option>
                <option value="explosive">Взрывчатка</option>
                <option value="medical">Медицина</option>
                <option value="storage">Хранение</option>
                <option value="tool">Инструменты</option>
                <option value="shield">Щиты</option>
                <option value="implant">Импланты</option>
                <option value="equipment">Прочее</option>
            </select>
        </label>
        <label>
            Сортировка
            <select id="catalog-sort">
                <option value="name:asc">Название А—Я</option>
                <option value="name:desc">Название Я—А</option>
                <option value="category:asc">Категория</option>
                <option value="prototype_id:asc">Prototype ID</option>
            </select>
        </label>
        <label class="catalog-toggle">
            <input id="catalog-unique" type="checkbox"> Только уникальные предметы форка
        </label>
    </div>
    <p class="muted" id="catalog-count">Каталог загружает до 60 результатов за поиск. В выбранном форке учитываются его предметы, родительские форки и базовые предметы.</p>
</div>
<div id="catalog-results" class="equipment-catalog-results" data-search-url="{{ route('equipment-items.search') }}">
    <div class="panel muted">Введи минимум 2 символа или выбери категорию.</div>
</div>
<style>
    .equipment-toolbar {
        display: grid;
        grid-template-columns: minmax(180px, 1fr) minmax(150px, 0.5fr) minmax(150px, 0.6fr) minmax(150px, 0.7fr);
        align-items: end;
        gap: 1rem;
    }
    .catalog-toggle {
        display: flex;
        align-items: center;
        gap: 0.55rem;
        min-height: 44px;
        font-size: var(--fs-sm);
    }
    .catalog-toggle input {
        width: auto;
    }
    .equipment-catalog-results {
        display: grid;
        gap: 0.8rem;
        margin-top: 1rem;
    }
    .equipment-card {
        border: 1px solid var(--line, #344);
        padding: 1rem;
        border-radius: 10px;
        background: rgba(255, 255, 255, 0.02);
    }
    .equipment-card-head {
        display: flex;
        justify-content: space-between;
        gap: 1rem;
        align-items: start;
    }
    .equipment-card h3 {
        margin: 0.1rem 0 0.4rem;
        overflow-wrap: anywhere;
    }
    .equipment-card pre {
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        max-height: 260px;
        overflow: auto;
        font-size: var(--fs-sm);
        background: rgba(0, 0, 0, 0.2);
        padding: 0.7rem;
        border-radius: 6px;
    }
    .equipment-card-meta {
        font-size: var(--fs-sm);
        opacity: 0.75;
        overflow-wrap: anywhere;
    }
    .equipment-card-actions {
        display: flex;
        gap: 0.6rem;
        flex-wrap: wrap;
        margin-top: 0.7rem;
    }
    .equipment-card a {
        color: inherit;
    }
    .equipment-sprite-frame {
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 180px;
        margin: 0.8rem 0;
        padding: 0.6rem;
        border: 1px solid var(--line, #344);
        background: radial-gradient(ellipse, #1b2b32, #0a1216);
        border-radius: 8px;
    }
    .equipment-sprite {
        display: block;
        width: 112px;
        height: 112px;
        object-fit: contain;
        image-rendering: pixelated;
        filter: drop-shadow(0 3px 5px #0008);
    }
    .sprite-preview {
        margin: 0.8rem 0;
    }
    .equipment-card pre {
        color: var(--text, #d4e6e6);
        line-height: 1.6;
    }
    /* Версии предмета из разных форков: вкладки в виде папок. */
    .equipment-tabs {
        display: flex;
        gap: 3px;
        margin: 0 0 -1px;
        padding-left: 0.4rem;
        overflow-x: auto;
        scrollbar-width: thin;
    }
    .equipment-tab {
        /* Ширина фиксирована (11rem), но при большом числе вкладок они сжимаются до 5.5rem, затем появляется прокрутка. */
        flex: 0 1 11rem;
        min-width: 5.5rem;
        padding: 0.45rem 0.8rem;
        border: 1px solid var(--line, #344);
        border-bottom: 0;
        border-radius: 8px 8px 0 0;
        background: rgba(255, 255, 255, 0.03);
        color: inherit;
        font: inherit;
        font-size: var(--fs-sm);
        text-align: center;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        opacity: 0.7;
        cursor: pointer;
    }
    .equipment-tab:hover { opacity: 1; }
    .equipment-tab[aria-selected='true'] {
        position: relative;
        z-index: 1;
        opacity: 1;
        background: #141c22;
        box-shadow: 0 1px 0 #141c22;
    }
    .equipment-tab:focus-visible { outline: 2px solid currentColor; outline-offset: -2px; }
    .equipment-group > div:last-child > .equipment-card {
        border-top-left-radius: 0;
        background: #141c22;
    }
    @media (max-width: 650px) {
        .equipment-toolbar {
            grid-template-columns: 1fr;
        }
        .equipment-card-head {
            flex-direction: column;
        }
    }
</style>
@push('scripts')
@vite('resources/js/pages/equipment-catalog.js')
@endpush
@endsection
