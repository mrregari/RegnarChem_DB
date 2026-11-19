@extends('layouts.app')
@section('title', 'Изменить набор')
@section('content')
<section class="hero compact-hero"><div class="eyebrow">РЕДАКТИРОВАНИЕ // НАБОР СНАРЯЖЕНИЯ</div><h1>Изменить набор_</h1><p class="lead">Состав набора задаётся при создании. Здесь можно изменить название, описание, роль и категорию.</p></section>
<form class="panel form-panel" action="{{ route('my.loadouts.update', $loadout->id) }}" method="POST">@csrf @method('PUT')
    <label>Название <input name="name" required maxlength="255" value="{{ old('name', $loadout->name) }}"></label>
    <label>Роль <input name="role" required maxlength="100" value="{{ old('role', $loadout->role) }}"></label>
    <label>Категория <select name="category_id" required>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id', $loadout->category_id) == $category->id)>{{ $category->name }}</option>@endforeach</select></label>
    <label>Описание <textarea name="description" maxlength="5000">{{ old('description', $loadout->description) }}</textarea></label>
    <button class="button" type="submit">Сохранить →</button> <a class="button button-outline" href="{{ route('my.index') }}">Отмена</a>
</form>
@endsection
