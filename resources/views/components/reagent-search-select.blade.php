@props([
    'name' => 'reagent',
    'label' => 'РЕАГЕНТ',
    'reagents' => collect(),
    'selected' => null,
    'placeholder' => 'Начни вводить название...',
])

@php
    $componentId = 'reagent-select-' . uniqid();
    $selectedName = $selected?->name ?? '';
    $selectedId = $selected?->id ?? '';
    $orderedReagents = $reagents->sortBy(function ($reagent) {
        $name = mb_strtolower($reagent->name);
        $category = mb_strtolower($reagent->category?->name ?? '');

        if (preg_match('/meralin|bicaridine|dermaline|kelotane/i', $name)) {
            return '0-' . $name;
        }

        if (str_contains($category, 'medicine') || str_contains($category, 'мед')) {
            return '1-' . $name;
        }

        return '2-' . $name;
    });
@endphp

<div class="reagent-search-select" data-reagent-select>
    <label for="{{ $componentId }}-input">{{ $label }}</label>
    <input id="{{ $componentId }}-input" type="search" value="{{ $selectedName }}"
        placeholder="{{ $placeholder }}" autocomplete="off" spellcheck="false"
        role="combobox" aria-autocomplete="list" aria-expanded="false"
        aria-controls="{{ $componentId }}-list" data-reagent-input required>
    <input type="hidden" name="{{ $name }}" value="{{ $selectedId }}" data-reagent-value>
    <div id="{{ $componentId }}-list" class="reagent-search-options" role="listbox" hidden>
        @foreach($orderedReagents as $reagent)
            <button type="button" class="reagent-search-option" role="option"
                aria-selected="false" tabindex="-1" data-reagent-option
                data-value="{{ $reagent->id }}"
                data-search="{{ mb_strtolower($reagent->name . ' ' . ($reagent->category?->name ?? '') . ' ' . ($reagent->source_fork ?? '')) }}">
                <span>{{ $reagent->name }}</span>
                <small>{{ $reagent->category?->name ?? $reagent->source_fork ?? 'Без категории' }}</small>
            </button>
        @endforeach
        <p class="reagent-search-empty" data-reagent-empty hidden>Реагенты не найдены</p>
    </div>
</div>
