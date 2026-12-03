<meta name="csrf-token" content="{{ csrf_token() }}">
<div id="ord-app"
     data-src="{{ route('tools.ordnance.data', [], false) }}"
     data-popularity-url="{{ route('tools.ordnance.popularity', [], false) }}"
     data-detail-template="{{ route('reagents.show', ['reagent' => 'REAGENT_ID'], false) }}"
     data-recipes-url="{{ route('tools.ordnance.recipes', [], false) }}"
     data-login-url="{{ route('login', [], false) }}"
     data-save-url="{{ auth()->check() ? route('tools.ordnance.recipes.store', [], false) : '' }}"
     data-update-url="{{ auth()->check() && $savedRecipe && $savedRecipe->user_id === auth()->id() ? route('tools.ordnance.recipes.update', $savedRecipe, false) : '' }}"
     data-recipe-title="{{ $savedRecipe?->title ?? '' }}"
     data-recipe-description="{{ $savedRecipe?->description ?? '' }}"
     data-recipe-visibility="{{ $savedRecipe?->visibility ?? 'public' }}"
     data-initial-recipe="{{ $savedRecipe ? base64_encode(json_encode($savedRecipe->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) : '' }}">
    <p class="muted" id="ord-loading">Загрузка калькулятора…</p>
    <noscript>Для калькулятора нужен JavaScript.</noscript>
    @include('components.ordnance.workspace')
</div>
@include('components.ordnance.save-dialog')
