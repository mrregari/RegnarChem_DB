@if($conditions)
    <p class="muted">
        @isset($conditions['min_temp']) Мин. температура в игре: {{ $conditions['min_temp'] }} K. @endisset
        @isset($conditions['max_temp']) Макс. температура в игре: {{ $conditions['max_temp'] }} K. @endisset
        @if(!empty($conditions['mixer']))
            Игровое оборудование: {{ implode(', ', $conditions['mixer']) }}.
        @endif
    </p>
@endif
