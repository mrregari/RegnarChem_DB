@php
    $effectRows = collect($chips ?? [])->filter(fn ($row) => is_array($row) && filled($row['chip'] ?? null))
        ->unique(fn ($row) => json_encode([$row['chip'], $row['tone'] ?? 'neutral', $row['kind'] ?? '', $row['conditions'] ?? [], $row['chance'] ?? null, $row['raw'] ?? null]))->values();
    $effectLimit = $limit ?? 5;
@endphp
@if($effectRows->isNotEmpty())
    <div class="reagent-effect-list" aria-label="{{ $heading ?? 'Эффекты' }}">
        <span class="eyebrow">{{ $heading ?? 'ЭФФЕКТЫ' }}</span>
        @foreach($effectRows->take($effectLimit) as $effect)
            <span class="effect-chip effect-{{ in_array($effect['tone'] ?? '', ['good','bad','info','neutral'], true) ? $effect['tone'] : 'neutral' }} effect-k-{{ $effect['kind'] ?? 'misc' }}" title="{{ implode('; ', array_filter([$effect['text'] ?? $effect['raw'] ?? $effect['chip'], ...(array) ($effect['conditions'] ?? []), $effect['chance'] ?? null])) }}">{{ $effect['chip'] }}</span>
        @endforeach
        @if($effectRows->count() > $effectLimit)
            <span class="muted">ещё {{ $effectRows->count() - $effectLimit }} — в карточке</span>
        @endif
    </div>
@elseif(!empty($emptyMessage))
    <p class="muted">{{ $emptyMessage }}</p>
@endif
