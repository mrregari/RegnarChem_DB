@extends('layouts.app')
@section('title', 'Изменить химикат')
@section('content')
<section class="hero compact-hero"><div class="eyebrow">РЕДАКТИРОВАНИЕ // ХИМИКАТ</div><h1>Изменить химикат_</h1></section>
<form class="panel form-panel" action="{{ route('my.reagents.update', $reagent->id) }}" method="POST">@csrf @method('PUT')
    <label>Название <input name="name" required maxlength="255" value="{{ old('name', $reagent->name) }}"></label>
    <label>Категория <select name="category_id" required>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id', $reagent->category_id) == $category->id)>{{ $category->name }}</option>@endforeach</select></label>
    <label>Описание <textarea name="description" maxlength="5000">{{ old('description', $reagent->description) }}</textarea></label>
    <label>Эффекты <textarea name="effects" maxlength="5000">{{ old('effects', $reagent->effects) }}</textarea></label>
    <label>Цвет (HEX) <input name="color" placeholder="#a6e073" pattern="#[0-9a-fA-F]{6}" value="{{ old('color', $reagent->color) }}"></label>
    <button class="button" type="submit">Сохранить →</button> <a class="button button-outline" href="{{ route('my.index') }}">Отмена</a>
</form>
@endsection
