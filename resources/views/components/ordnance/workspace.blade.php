{{-- Порядок включения задаёт порядок блоков; размеры и позиции — resources/css/components/ordnance-layout.css. --}}
<div class="ord-grid" id="ord-workspace">
    @include('components.ordnance.panels.goal')
    @include('components.ordnance.panels.builder')
    @include('components.ordnance.panels.outcome')
    @include('components.ordnance.panels.craft')
    @include('components.ordnance.panels.surface')
    @include('components.ordnance.panels.fork-recipes')
</div>
