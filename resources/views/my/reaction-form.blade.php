@extends('layouts.app')
@section('title', 'Изменить рецепт')
@section('content')
<section class="hero compact-hero"><div class="eyebrow">РЕДАКТИРОВАНИЕ // РЕАКЦИЯ</div><h1>Изменить рецепт_</h1><p class="lead">Количество ингредиентов указывается на одну единицу готового продукта.</p></section>
<form class="panel form-panel" action="{{ route('my.reactions.update', $reaction->id) }}" method="POST">@csrf @method('PUT')
    <label>Название рецепта <input name="name" required maxlength="255" value="{{ old('name', $reaction->name) }}"></label>
    <label>Результат <select name="result_reagent_id" required>@foreach($reagents as $reagent)<option value="{{ $reagent->id }}" @selected(old('result_reagent_id', $reaction->result_reagent_id) == $reagent->id)>{{ $reagent->name }}</option>@endforeach</select></label>
    <label>Описание <textarea name="description" maxlength="5000">{{ old('description', $reaction->description) }}</textarea></label>
    <h2>Ингредиенты // ед. на 1 ед. результата</h2>
    <div class="grid">@foreach($reagents as $reagent)<label>{{ $reagent->name }} <input type="number" step="0.01" min="0.01" max="10000" name="ingredients[{{ $reagent->id }}]" value="{{ old('ingredients.'.$reagent->id, ($reaction->ingredients ?? [])[$reagent->id] ?? '') }}" placeholder="—"></label>@endforeach</div>
    <p class="muted">Пустые поля не учитываются.</p>
    <button class="button" type="submit">Сохранить →</button> <a class="button button-outline" href="{{ route('my.index') }}">Отмена</a>
</form>
@endsection
