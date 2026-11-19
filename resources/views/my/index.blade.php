@extends('layouts.app')
@section('title', 'Мои записи')
@section('content')
@php($labels = ['draft' => 'на модерации', 'published' => 'опубликовано', 'rejected' => 'отклонено'])
<section class="hero compact-hero"><div class="eyebrow">ЛИЧНЫЙ КАБИНЕТ</div><h1>Мои записи_</h1><p class="muted">Здесь можно изменить или удалить свои реагенты, рецепты и наборы снаряжения. После правки опубликованная запись снова уходит на модерацию.</p></section>

@foreach([
    ['title' => 'Реагенты', 'items' => $reagents, 'route' => 'reagents', 'param' => 'reagent', 'show' => 'reagents.show', 'create' => 'reagents.create'],
    ['title' => 'Рецепты', 'items' => $reactions, 'route' => 'reactions', 'param' => 'reaction', 'show' => null, 'create' => 'reactions.create'],
    ['title' => 'Наборы снаряжения', 'items' => $loadouts, 'route' => 'loadouts', 'param' => 'loadout', 'show' => 'loadouts.show', 'create' => 'loadouts.create'],
] as $block)
<section class="panel">
    <div class="section-heading"><h2>{{ $block['title'] }} // {{ $block['items']->count() }}</h2><a href="{{ route($block['create']) }}">+ Добавить</a></div>
    @forelse($block['items'] as $item)
        <div class="my-row">
            <div>
                @if($block['show'])<a href="{{ route($block['show'], $item->id) }}">{{ $item->name }}</a>@else{{ $item->name }}@endif
                <small class="muted"> · {{ $labels[$item->status] ?? $item->status }}</small>
            </div>
            <div class="my-actions">
                <a class="button button-outline button-small" href="{{ route('my.'.$block['route'].'.edit', $item->id) }}">Изменить</a>
                <form method="POST" action="{{ route('my.'.$block['route'].'.destroy', $item->id) }}" onsubmit="return confirm('Удалить запись «{{ e($item->name) }}»? Действие необратимо.')">@csrf @method('DELETE')<button class="button button-outline button-small" type="submit">Удалить</button></form>
            </div>
        </div>
    @empty
        <p class="muted">Пока нет записей.</p>
    @endforelse
</section>
@endforeach
@endsection
