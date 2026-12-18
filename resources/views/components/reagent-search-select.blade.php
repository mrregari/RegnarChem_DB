@props([
    'name' => 'reagent',
    'label' => 'РЕАГЕНТ',
    'reagents' => collect(),
    'selected' => null,
    'placeholder' => 'Начни вводить название...',
])

@php
    $componentId = 'reagent-select-' . uniqid();
    $selectedId = $selected?->id ?? '';
    $orderedReagents = $reagents->sortBy(function ($reagent) {
        $name = mb_strtolower($reagent->name);
        $category = mb_strtolower($reagent->category?->name ?? '');
        $upstream = mb_strtolower((string) $reagent->upstream_id);
        if (in_array($upstream, ['meralin', 'meralyne', 'cmmeralyne', 'bicaridine', 'dermaline', 'kelotane'], true)) {
            return '0-' . $name;
        }
        if (str_contains($category, 'medicine') || str_contains($category, 'мед')) {
            return '1-' . $name;
        }
        return '2-' . $name;
    });
@endphp

<div class="reagent-search-select" data-reagent-select data-placeholder="{{ $placeholder }}">
    <label for="{{ $componentId }}">{{ $label }}</label>
    <select id="{{ $componentId }}" name="{{ $name }}" data-reagent-value required>
        <option value="">Выбери реагент</option>
        @foreach($orderedReagents as $reagent)
            @php
                $details = implode(' · ', array_filter([$reagent->category?->name, $reagent->source_fork]));
                $aliases = array_filter([
                    $reagent->name,
                    $reagent->upstream_id,
                    $reagent->extra_data['name'] ?? null,
                    $reagent->extra_data['nameRu'] ?? null,
                    $details,
                ], 'is_string');
            @endphp
            <option value="{{ $reagent->id }}" @selected((string) $selectedId === (string) $reagent->id)
                data-search="{{ implode(' ', $aliases) }}" data-detail="{{ $details }}">{{ $reagent->name }}</option>
        @endforeach
    </select>
</div>
