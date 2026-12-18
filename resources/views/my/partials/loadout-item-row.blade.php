@php($slotLabels = ['head' => 'Голова', 'eyes' => 'Глаза', 'mask' => 'Маска', 'outer clothing' => 'Верхняя одежда', 'jumpsuit' => 'Комбинезон', 'back' => 'Спина', 'belt' => 'Пояс', 'gloves' => 'Перчатки', 'shoes' => 'Обувь', 'pocket' => 'Карман', 'weapon' => 'Основной предмет', 'sidearm' => 'Дополнительный предмет', 'ammo' => 'Боеприпасы', 'grenade' => 'Гранаты', 'utility' => 'Инструмент / другое'])
<div class="loadout-edit-row" data-editor-row>
    <strong data-editor-name>{{ $row['name'] }}</strong>
    <input type="hidden" name="items[{{ $index }}][id]" value="{{ $row['id'] }}">
    <input type="hidden" name="items[{{ $index }}][equipment_item_id]" value="{{ $row['equipment_item_id'] }}" data-editor-item-id>
    <label>Слот <select name="items[{{ $index }}][slot]" required>
        @if(!array_key_exists($row['slot'], $slotLabels))
            <option value="{{ $row['slot'] }}" selected>{{ $row['slot'] }}</option>
        @endif
        @foreach($slotLabels as $key => $label)
            <option value="{{ $key }}" @selected($row['slot'] === $key)>{{ $label }}</option>
        @endforeach
    </select></label>
    <label>
        Количество
        <input name="items[{{ $index }}][quantity]" type="number" min="1" max="100" required value="{{ $row['quantity'] }}">
    </label>
    <label>Заметка <input name="items[{{ $index }}][notes]" maxlength="1000" value="{{ $row['notes'] }}"></label>
    <button type="button" class="button button-outline button-small" data-editor-remove hidden>Убрать позицию</button>
</div>
