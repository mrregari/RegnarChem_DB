@extends('layouts.app')
@section('title', $loadout->name)
@section('content')
<section class="hero">
    <a href="{{ route('loadouts.index') }}">← Все билды</a>
    <div class="eyebrow" style="margin-top:25px">{{ $loadout->category->name }} // {{ $loadout->role }}</div>
    <h1>{{ $loadout->name }}</h1>
    <p class="muted">Автор: {{ $loadout->user->name }} · Статус: {{ $loadout->status }}</p>
</section>
@if(auth()->check() && auth()->user()->role !== 'guest')
    @if($loadout->status === 'published')
        <form method="POST" action="{{ route('favorites.toggle', ['loadout', $loadout->id]) }}">
            @csrf
            <button class="button button-outline" type="submit">☆ В избранное / убрать</button>
        </form>
    @endif
@endif
@if(auth()->check() && (auth()->user()->isAdmin() || (auth()->user()->role === 'user' && auth()->id() === $loadout->user_id)))
    <p><a href="{{ route('my.loadouts.edit', $loadout) }}">Изменить состав набора ↗</a></p>
@endif
<section class="panel">
    <h2>Комплектация</h2>
    <p class="detail-body muted">{{ $loadout->description }}</p>
    <ul class="list">
        @foreach($loadout->items as $item)
            <li>
                <span class="tag">{{ $item->slot }}</span> {{ $item->item_name }} × {{ $item->quantity }}
                @if($item->equipmentItem)
                    <span class="muted">· {{ $item->equipmentItem->source_name ?? $item->equipmentItem->source_fork }}</span>
                    @if($item->equipmentItem->source_url)
                        <a href="{{ $item->equipmentItem->source_url }}" target="_blank" rel="noopener">YAML ↗</a>
                    @endif
                @endif
                @if($item->notes)<span class="muted">— {{ $item->notes }}</span>@endif
            </li>
        @endforeach
    </ul>
</section>
<section class="panel">
    <h2>Комментарии // {{ $loadout->comments->count() }}</h2>
    @foreach($loadout->comments as $comment)
        <div class="comment">
            <small>{{ $comment->user->name }} · {{ $comment->created_at->format('d.m.Y H:i') }}</small>
            <p>{{ $comment->content }}</p>
        </div>
    @endforeach
    @if($loadout->status === 'published')
        @if(auth()->check() && auth()->user()->role !== 'guest')
            <form method="POST" action="{{ route('comments.store') }}">
                @csrf
                <input type="hidden" name="type" value="loadout"><input type="hidden" name="id" value="{{ $loadout->id }}">
                <label>
                    Ваш комментарий
                    <textarea name="content" required maxlength="2000"></textarea>
                </label>
                <button class="button" type="submit">Отправить →</button>
            </form>
        @else
            <p class="muted">Комментарии доступны зарегистрированным пользователям.</p>
        @endif
    @endif
</section>
@endsection
