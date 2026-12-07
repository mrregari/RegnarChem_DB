@if($changes !== [])
    <div class="reagent-fork-changes">
        @php($shownChanges = ($compact ?? false) ? array_slice($changes, 0, 3, true) : $changes)
        @foreach($shownChanges as $fork => $flags)
            <p class="muted">
                <strong>{{ config('game_sources.'.$fork.'.name', $fork) }}:</strong>
                @if(isset($flags['reagent_modified'])) <span class="tag">Свойства изменены</span> @endif
                @if(isset($flags['recipe_modified'])) <span class="tag">Рецепт изменён</span> @endif
                @if(isset($flags['recipe_blocked'])) <span class="tag">Есть недоступный рецепт</span> @endif
                @if(isset($flags['reagent_blocked'])) <span class="tag">Реагент недоступен</span> @endif
            </p>
        @endforeach
        @if(count($shownChanges) < count($changes))
            <small class="muted">Ещё {{ count($changes) - count($shownChanges) }} форков — в карточке</small>
        @endif
        <small class="muted">Отметки из экспорта, не реконструкция изменённой версии.</small>
    </div>
@endif
