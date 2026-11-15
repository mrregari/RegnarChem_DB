# Экстракторы данных SS14 (Python)

Служебные скрипты, которые скачивают прототипы игры и собирают `data.json` / `storage/app/equipment-items.json`.
Запускать вручную не нужно: Laravel сам запускает их в фоне, если данных нет или они старше `DATA_MAX_AGE_DAYS`
(`php artisan data:ensure` показывает состояние, `php artisan data:ensure --run` обновляет сразу).

Сюда же нужно положить `config.py` из старого проекта (его импортируют оба скрипта).
Нужны Python 3 и пакет `pyyaml` (`pip install pyyaml`).
