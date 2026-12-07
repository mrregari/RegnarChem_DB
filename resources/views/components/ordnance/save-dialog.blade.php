@if(auth()->check())
<dialog class="ord-recipe-dialog" id="ord-recipe-dialog">
    <form id="ord-recipe-save-form" class="panel" method="dialog">
        <div class="section-heading">
            <h2>Сохранить игровой рецепт</h2>
            <button class="button button-outline button-small" type="button" data-recipe-dialog-close aria-label="Закрыть">✕</button>
        </div>
        <label>
            Название<input name="title" type="text" minlength="2" maxlength="100" required placeholder="Например, штурмовой состав">
        </label>
        <label>
            Описание
            <textarea name="description" maxlength="1200" rows="3" placeholder="Назначение и особенности состава"></textarea>
        </label>
        <label>Доступ
            <select name="visibility">
                <option value="public">Общий — публикация в каталоге и оценка пользователями</option>
                <option value="private">Личный — виден только мне</option>
            </select>
        </label>
        <p class="muted" id="ord-recipe-save-status" role="status"></p>
        <div class="ord-module-actions">
            <button class="button" type="submit">Сохранить рецепт</button>
            <button class="button button-outline" type="button" data-recipe-dialog-close>Отмена</button>
        </div>
    </form>
</dialog>
@endif
