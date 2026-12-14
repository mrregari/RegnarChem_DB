@extends('layouts.app')
@section('title', 'Изменить набор')
@section('content')
<section class="hero compact-hero">
    <div class="eyebrow">РЕДАКТИРОВАНИЕ // НАБОР СНАРЯЖЕНИЯ</div>
    <h1>Изменить набор</h1>
    <p class="lead">Изменяй сведения и состав набора. Правки владельца отправляют опубликованный набор на повторную модерацию.</p>
</section>
<form class="panel form-panel" action="{{ route('my.loadouts.update', $loadout->id) }}" method="POST">
    @csrf
    @method('PUT')
    <label>Название <input name="name" required maxlength="255" value="{{ old('name', $loadout->name) }}"></label>
    <label>Роль <input name="role" required maxlength="100" value="{{ old('role', $loadout->role) }}"></label>
    <label>
        Категория
        <select name="category_id" required>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" @selected(old('category_id', $loadout->category_id) == $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
    </label>
    <label>
        Описание
        <textarea name="description" maxlength="5000">{{ old('description', $loadout->description) }}</textarea>
    </label>
    <section id="loadout-editor" data-search-url="{{ route('equipment-items.search', [], false) }}">
        <h2>Комплектация</h2>
        <p class="muted">Источник новых предметов: {{ $equipmentSource ?? 'Все форки' }}. Ранее выбранные предметы сохраняются независимо от текущего фильтра.</p>
        <input type="hidden" name="items_present" value="{{ $loadout->items->isNotEmpty() || count($editorRows) ? 1 : 0 }}" data-composition-marker>
        <div data-editor-rows class="loadout-edit-rows">
            @foreach($editorRows as $index => $row)
                @include('my.partials.loadout-item-row', ['index' => $index, 'row' => $row])
            @endforeach
        </div>
        <div data-editor-search hidden>
            <label for="loadout-edit-query">Добавить предмет из каталога</label>
            <input id="loadout-edit-query" type="search" placeholder="Название или Prototype ID" maxlength="100" autocomplete="off" data-editor-query>
            <p class="muted" data-editor-status role="status" aria-live="polite"></p>
            <div class="loadout-edit-results" data-editor-results></div>
        </div>
        <template data-editor-template>
            @include('my.partials.loadout-item-row', ['index' => '__INDEX__', 'row' => ['id' => null, 'equipment_item_id' => null, 'name' => '', 'slot' => 'utility', 'quantity' => 1, 'notes' => '']])
        </template>
    </section>
    <button class="button" type="submit">Сохранить →</button>
    <a class="button button-outline" href="{{ route('my.index') }}">Отмена</a>
</form>
@endsection
@push('scripts')
    <script src="{{ asset('js/loadout-editor.min.js') }}" defer></script>
@endpush
<style>
    .loadout-edit-rows,
    .loadout-edit-results {
        display: grid;
        gap: 0.65rem;
        margin: 0.75rem 0;
    }
    .loadout-edit-row {
        border: 1px solid var(--line, #344);
        padding: 0.8rem;
        border-radius: 8px;
        display: grid;
        gap: 0.55rem;
        min-width: 0;
    }
    .loadout-edit-row strong {
        overflow-wrap: anywhere;
    }
    .loadout-edit-result {
        text-align: left;
        overflow-wrap: anywhere;
    }
    .loadout-edit-result small {
        display: block;
        color: var(--muted);
    }
</style>
