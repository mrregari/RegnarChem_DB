<?php

namespace App\Support;

use App\Models\Reagent;
use Illuminate\Support\Facades\Cache;

/**
 * Превращает технические строки эффектов экстрактора в структурированные,
 * понятные русскоязычные описания, сгруппированные по способу применения.
 *
 * Исходные данные не изменяются и не удаляются: этот класс только читает
 * extra_data['verifiedMechanics'] и поле effects. Строки, которые не удалось
 * разобрать, сохраняются как есть (known = false) и показываются отдельно.
 */
class ReagentEffectPresenter
{
    /** id реагента => русское/английское название. Заполняется лениво или вручную (в тестах). */
    public static ?array $reagentNames = null;

    public const SECTIONS = [
        'ingest' => 'Эффекты при употреблении',
        'body' => 'Изменения здоровья и состояния персонажа',
        'contact' => 'Эффекты при контакте',
        'surface' => 'Воздействие на окружающую среду',
        'physics' => 'Физические свойства',
        'other' => 'Дополнительные игровые свойства',
        'unknown' => 'Эффекты без перевода (исходный текст)',
    ];

    /** Путь метаболизма из квадратных скобок: [Digestion], [Bloodstream] и т.д. */
    private const PATHS = [
        'Digestion' => ['В желудке', 'ingest'],
        'Bloodstream' => ['В крови', 'body'],
        'Respiration' => ['При вдыхании', 'body'],
        'Drink' => ['Как напиток', 'ingest'],
        'Food' => ['Как еда', 'ingest'],
        'Alcohol' => ['Как алкоголь', 'ingest'],
        'Medicine' => ['Как лекарство', 'body'],
        'Poison' => ['Как яд', 'body'],
        'Narcotic' => ['Как наркотик', 'body'],
        'Gas' => ['Как газ', 'body'],
        'Metabolites' => ['Метаболиты', 'body'],
        'Cryogenic' => ['Криогенный обмен', 'body'],
    ];

    private const DAMAGE = [
        'Blunt' => 'тупой урон', 'Slash' => 'режущий урон', 'Piercing' => 'колющий урон',
        'Brute' => 'физический урон', 'Burn' => 'ожоги', 'Heat' => 'тепловой урон', 'Cold' => 'холодовой урон',
        'Shock' => 'электрический урон', 'Poison' => 'токсины', 'Caustic' => 'едкий урон',
        'Asphyxiation' => 'удушье', 'Bloodloss' => 'кровопотеря', 'Radiation' => 'радиация',
        'Cellular' => 'клеточный урон', 'Genetic' => 'генетический урон', 'Structural' => 'структурный урон',
        'Airloss' => 'нехватка воздуха', 'Dehydration' => 'обезвоживание',
    ];

    private const SIMPLE = [
        'Satiate' => 'Насыщение', 'Vomit' => 'Рвота', 'Jitter' => 'Дрожь', 'Drunk' => 'Опьянение',
        'Flammable' => 'Горючее вещество', 'Electrocution' => 'Удар электрическим током', 'Explosion' => 'Взрыв',
        'Oxygenates blood' => 'Насыщает кровь кислородом', 'Cures disease' => 'Лечит болезнь',
        'Resets narcolepsy' => 'Сбрасывает нарколепсию', 'Paralyze' => 'Паралич',
        'Polymorph' => 'Превращение (полиморф)', 'ModifyBleed' => 'Изменяет кровотечение (значение не извлечено)',
        'ModifyKnockdown' => 'Изменяет время нахождения на земле (значение не извлечено)',
        'ModifyStatusEffect' => 'Изменяет игровой статус (какой именно — не извлечено)',
        'AmbientDrugFlavorText' => 'Показывает ощущения от препарата',
        'Toxic' => 'Токсичное воздействие',
        'MovespeedModifier' => 'Изменяет скорость передвижения (значение не извлечено)',
        'Addicting' => 'Вызывает привыкание', 'CureZombieInfection' => 'Лечит зомби-инфекцию',
        'ModifyParalysis' => 'Изменяет паралич (значение не извлечено)',
        'TakeStaminaDamage' => 'Наносит урон выносливости (значение не извлечено)',
        'SuppressPain' => 'Подавляет боль', 'RegenerateOrgan' => 'Регенерирует орган',
        'CleanBloodstream' => 'Очищает кровоток',
    ];

    private const STATUS = [
        'Drowsiness' => 'Сонливость', 'Stutter' => 'Заикание', 'Jitter' => 'Дрожь', 'Stun' => 'Оглушение',
        'KnockedDown' => 'Сбивание с ног', 'SlowedDown' => 'Замедление', 'Muted' => 'Немота',
        'ForcedSleep' => 'Принудительный сон', 'Pacified' => 'Умиротворение', 'SeeingRainbows' => 'Радужное зрение',
        'Drunk' => 'Опьянение', 'RadioImmunity' => 'Невосприимчивость к радио',
        'TemporaryBlindness' => 'Временная слепота', 'Adrenaline' => 'Адреналин',
    ];

    private const EMOTE = [
        'Scream' => 'крик', 'Cough' => 'кашель', 'Sneeze' => 'чихание', 'Laugh' => 'смех',
        'Cry' => 'плач', 'Gasp' => 'вздох', 'Yawn' => 'зевок',
    ];

    private const MOB_STATE = ['Alive' => 'жив', 'Dead' => 'мёртв', 'Critical' => 'в критическом состоянии', 'Invalid' => 'недопустимое'];

    /** Эффект для карточки каталога: чем меньше число, тем важнее. */
    private const PRIORITY = ['damage' => 1, 'heal' => 1, 'temp' => 2, 'status' => 3, 'add' => 4, 'effect' => 5, 'misc' => 6, 'noise' => 9];

    /**
     * Разбирает одну исходную строку.
     *
     * @return array{raw:string,section:string,path:?string,pathLabel:?string,kind:string,text:string,details:array,conditions:array,chance:?string,known:bool,tone:string}|null
     */
    public static function parse(string $raw): ?array
    {
        $line = trim(strip_tags($raw));
        $line = trim((string) preg_replace('/\s+/u', ' ', $line), " \t\n\r•;·");
        // Пустой узел источника: "[Digestion] Effect:" без содержимого.
        if ($line === '' || preg_match('/^(?:\[[^\]]+\]\s*)?(?:Effect|Эффект)\s*:?\s*$/iu', $line)) {
            return null;
        }

        $item = ['raw' => $line, 'section' => 'other', 'path' => null, 'pathLabel' => null, 'kind' => 'misc',
            'text' => '', 'details' => [], 'conditions' => [], 'chance' => null, 'known' => true, 'tone' => 'neutral'];

        $body = $line;
        if (preg_match('/^\[([^\]]+)\]\s*(.*)$/u', $body, $m)) {
            $item['path'] = $m[1];
            [$label, $section] = self::PATHS[$m[1]] ?? [$m[1], 'body'];
            $item['pathLabel'] = $label;
            $item['section'] = $section;
            $body = $m[2];
        }

        // Шанс срабатывания: "@4%" в конце.
        if (preg_match('/\s*@\s*([0-9.]+)\s*%\s*$/u', $body, $m)) {
            $item['chance'] = 'шанс '.self::num((float) $m[1]).'%';
            $body = trim(substr($body, 0, -strlen($m[0])));
        }
        // Условия: "(if A, B)" в конце.
        if (preg_match('/\s*\(if\s+(.+)\)\s*$/u', $body, $m)) {
            $item['conditions'] = array_values(array_filter(array_map(
                fn ($c) => self::condition(trim($c)),
                preg_split('/,\s*(?![^\[]*\])/u', $m[1]) ?: []
            )));
            $body = trim(substr($body, 0, -strlen($m[0])));
        }
        // Хвостовые маркеры "[Touch]" не несут смысла для читателя.
        $body = trim((string) preg_replace('/\s*\[(?:Touch|Digestion)\]\s*$/u', '', $body));

        // Область применения по префиксу.
        if (preg_match('/^Tile:\s*(.*)$/iu', $body, $m)) {
            $item['section'] = 'surface';
            return self::surface($item, trim($m[1]));
        }
        if (preg_match('/^On touch:\s*(.*)$/iu', $body, $m)) {
            $item['section'] = 'contact';
            return self::contact($item, trim($m[1]));
        }
        if (preg_match('/^Reactive:\s*(.*)$/iu', $body, $m)) {
            $item['section'] = 'contact';
            return self::reactive($item, trim($m[1]));
        }
        if (preg_match('/^Phase change:\s*(.*)$/iu', $body, $m)) {
            $item['section'] = 'physics';
            $item['kind'] = 'misc';
            $item['text'] = (string) preg_replace_callback('/(melts|boils) at (-?[0-9.]+)K/iu',
                fn ($x) => (strtolower($x[1]) === 'melts' ? 'плавится при ' : 'кипит при ').self::num((float) $x[2]).' K', $m[1]);
            $item['text'] = mb_strtoupper(mb_substr($item['text'], 0, 1)).mb_substr($item['text'], 1);
            return $item;
        }

        return self::metabolic($item, $body);
    }

    /** Разбор тела эффекта метаболизма (после пути, шанса и условий). */
    private static function metabolic(array $item, string $body): array
    {
        // Урон / лечение, возможно несколько подряд: "Deals Poison 1 Deals Asphyxiation 1" и "Heals Brute 3 (even)".
        if (preg_match_all('/(Deals|Heals)\s+([A-Za-z]+)\s+(-?[0-9.]+)(\s*\(even\))?/u', $body, $all, PREG_SET_ORDER)
            && trim((string) preg_replace('/(Deals|Heals)\s+[A-Za-z]+\s+-?[0-9.]+(\s*\(even\))?/u', '', $body)) === '') {
            $deal = [];
            $heal = [];
            foreach ($all as $d) {
                $type = self::DAMAGE[$d[2]] ?? $d[2];
                $entry = $type.' '.self::num((float) $d[3]).(! empty($d[4]) ? ' (равномерно)' : '');
                $item['details'][] = ['type' => $d[2], 'label' => $type, 'amount' => (float) $d[3], 'mode' => $d[1]];
                if ($d[1] === 'Deals') {
                    $deal[] = $entry;
                } else {
                    $heal[] = $entry;
                }
            }
            $parts = [];
            if ($deal) $parts[] = 'Наносит: '.implode(', ', $deal);
            if ($heal) $parts[] = 'Лечит: '.implode(', ', $heal);
            $item['text'] = implode('. ', $parts);
            $item['kind'] = $deal ? 'damage' : 'heal';
            $item['tone'] = $deal ? 'bad' : 'good';
            return $item;
        }
        if (preg_match('/^(Adds|Removes)\s+([0-9.]+)u\s+(\S+)$/u', $body, $m)) {
            $item['kind'] = 'add';
            $item['text'] = ($m[1] === 'Adds' ? 'Добавляет ' : 'Удаляет ').self::num((float) $m[2]).' ед. '.self::reagentName($m[3]);
            $item['details'][] = ['reagent' => $m[3], 'amount' => (float) $m[2], 'mode' => $m[1]];
            return $item;
        }
        if (preg_match('/^(Thirst|Hunger)\s+x(-?[0-9.]+)$/u', $body, $m)) {
            $item['kind'] = 'effect';
            $item['text'] = ($m[1] === 'Thirst' ? 'Жажда' : 'Голод').': множитель ×'.self::num((float) $m[2]);
            return $item;
        }
        if (preg_match('/^Temp\s+([+-]?[0-9.]+)$/u', $body, $m)) {
            $item['kind'] = 'temp';
            $item['text'] = 'Изменяет температуру тела: '.self::signed((float) $m[1]);
            return $item;
        }
        if (preg_match('/^Bleed\s+([+-]?[0-9.]+)$/u', $body, $m)) {
            $item['kind'] = 'effect';
            $item['text'] = 'Кровотечение: '.self::signed((float) $m[1]);
            return $item;
        }
        if (preg_match('/^Blood level\s+([+-]?[0-9.]+)$/u', $body, $m)) {
            $item['kind'] = 'effect';
            $item['text'] = 'Уровень крови: '.self::signed((float) $m[1]);
            return $item;
        }
        if (preg_match('/^Speed\s+(.+)$/u', $body, $m) && preg_match_all('/(walk|sprint)=([0-9.]+)/u', $m[1], $s, PREG_SET_ORDER)) {
            $item['kind'] = 'effect';
            $item['text'] = 'Скорость: '.implode(', ', array_map(fn ($x) => ($x[1] === 'walk' ? 'ходьба' : 'бег').' ×'.self::num((float) $x[2]), $s));
            return $item;
        }
        if (preg_match('/^Status:\s*(.+)$/u', $body, $m)) {
            $name = trim($m[1]);
            $item['kind'] = 'status';
            if (isset(self::STATUS[$name])) {
                $item['text'] = 'Статус: '.self::STATUS[$name];
            } elseif (isset(self::SIMPLE[$name])) {
                // Экстрактор не сохраняет, какой именно статус меняется — не выдумываем.
                $item['text'] = self::SIMPLE[$name];
            } else {
                $item['text'] = 'Статус: '.$name; $item['known'] = false;
            }
            return $item;
        }
        if (preg_match('/^Emote:\s*(\S+)$/u', $body, $m)) {
            $item['kind'] = 'effect';
            $item['text'] = 'Эмоция: '.(self::EMOTE[$m[1]] ?? $m[1]);
            $item['known'] = isset(self::EMOTE[$m[1]]);
            return $item;
        }
        if (preg_match('/^Popup \(([^)]*)\):\s*(.+)$/u', $body, $m)) {
            $item['kind'] = 'misc';
            $item['text'] = 'Сообщение игроку'.(trim($m[1]) === 'local' ? '' : ' ('.$m[1].')').': «'.trim($m[2]).'»';
            $item['known'] = false; // сам текст — внутренний ключ, перевода нет
            return $item;
        }
        if (preg_match('/^Effect:\s*(.+)$/u', $body, $m)) {
            return self::named($item, trim($m[1]));
        }
        return self::named($item, $body);
    }

    private static function named(array $item, string $name): array
    {
        $item['kind'] = 'effect';
        if (isset(self::SIMPLE[$name])) {
            $item['text'] = self::SIMPLE[$name];
            if ($name === 'Vomit') {
                $item['tone'] = 'bad';
            }
            return $item;
        }
        $item['text'] = $name;
        $item['known'] = false;
        return $item;
    }

    private static function surface(array $item, string $body): array
    {
        $item['kind'] = 'misc';
        if (preg_match('/^Ignites spilled reagent(?:\s*\(x([0-9.]+)\s*temperature\))?$/iu', $body, $m)) {
            $item['text'] = 'Воспламеняет разлитый реагент';
            if (! empty($m[1])) {
                $item['details'][] = ['label' => 'Множитель температуры', 'value' => '×'.self::num((float) $m[1])];
                $item['text'] .= '. Множитель температуры: ×'.self::num((float) $m[1]);
            }
            $item['tone'] = 'bad';
        } elseif (preg_match('/^Extinguishes fires on wet tiles$/iu', $body)) {
            $item['text'] = 'Тушит огонь на мокрых поверхностях';
        } elseif (preg_match('/^Cleans decals and puddles$/iu', $body) || preg_match('/^CleanDecalsReaction/iu', $body)) {
            $item['text'] = 'Очищает следы и лужи';
        } elseif (preg_match('/^Slippery surface/iu', $body)) {
            $item['text'] = 'Делает поверхность скользкой';
        } elseif (preg_match('/^Sticky surface/iu', $body)) {
            $item['text'] = 'Делает поверхность липкой и замедляет движение';
        } elseif (preg_match('/^Spills pooled reagent$/iu', $body)) {
            $item['text'] = 'Разливает накопленный реагент';
        } elseif (preg_match('/^CreateEntityTileReaction/iu', $body)) {
            $item['text'] = 'Создаёт объект на поверхности (подробности только в YAML игры)';
            $item['kind'] = 'noise';
        } elseif (preg_match('/^SpillIfPuddlePresentTileReaction/iu', $body)) {
            $item['text'] = 'Особая реакция разлива на лужи (подробности только в YAML игры)';
            $item['kind'] = 'noise';
        } else {
            $item['text'] = $body; $item['known'] = false;
        }
        return $item;
    }

    private static function contact(array $item, string $body): array
    {
        $item['kind'] = 'misc';
        if (preg_match('/^Ignites target$/iu', $body) || preg_match('/^starts fire on target$/iu', $body)) {
            $item['text'] = 'Поджигает цель'; $item['tone'] = 'bad';
        } elseif (preg_match('/^Forces target emote$/iu', $body)) {
            $item['text'] = 'Заставляет цель выполнить эмоцию';
        } else {
            $item['text'] = $body; $item['known'] = false;
        }
        return $item;
    }

    private static function reactive(array $item, string $body): array
    {
        $item['kind'] = 'misc';
        $map = [
            'Extinguish' => 'Тушит огонь на цели', 'ExtinguishReaction' => 'Тушит огонь на цели',
            'HealthChange' => 'Изменяет здоровье цели (параметры в данных не извлечены)',
            'EvenHealthChange' => 'Равномерно изменяет здоровье цели (параметры в данных не извлечены)',
            'ModifyBleed' => 'Изменяет кровотечение цели (параметры в данных не извлечены)',
            'AdjustTemperature' => 'Изменяет температуру цели (параметры в данных не извлечены)',
            'ChemSterilizeSurgical' => 'Стерилизует хирургические инструменты',
            'HolyIgnite' => 'Поджигает нежить и сверхъестественных существ',
        ];
        $key = trim((string) preg_replace('/\s*\[Touch\]\s*$/u', '', $body));
        if (isset($map[$key])) {
            $item['text'] = $map[$key];
        } else {
            $item['text'] = $key; $item['known'] = false;
        }
        return $item;
    }

    /** Одно условие "(if …)" → человекочитаемая фраза или null, если условие бессодержательно. */
    private static function condition(string $c): ?string
    {
        if ($c === '' || $c === 'MetabolizerTypeCondition') return $c === '' ? null : 'зависит от типа метаболизма';
        if (preg_match('/^(\S+) in range ([0-9.]+)\.\.([0-9.]+)u$/u', $c, $m)) {
            return self::condName($m[1]).' — от '.self::num((float) $m[2]).' до '.self::num((float) $m[3]).' ед.';
        }
        if (preg_match('/^(\S+) ([<>]) ([0-9.]+)u$/u', $c, $m)) {
            return self::condName($m[1]).' '.($m[2] === '>' ? 'больше' : 'меньше').' '.self::num((float) $m[3]).' ед.';
        }
        if (preg_match('/^(\S+) present$/u', $c, $m)) return self::condName($m[1]).' присутствует';
        if (preg_match('/^body temp ([<>]) ([0-9.]+)K$/u', $c, $m)) {
            return 'температура тела '.($m[1] === '>' ? 'выше' : 'ниже').' '.self::num((float) $m[2]).' K';
        }
        if (preg_match('/^mob state:\s*\[(.*)\]$/u', $c, $m)) {
            $states = array_map(fn ($s) => self::MOB_STATE[trim($s, " '\"")] ?? trim($s, " '\""), explode(',', $m[1]));
            return 'состояние: '.implode(' / ', $states);
        }
        return $c; // неизвестное условие сохраняем как есть
    }

    private static function condName(string $id): string
    {
        return $id === 'self' ? 'этого реагента' : self::reagentName($id);
    }

    /** Название реагента по id; при отсутствии в базе возвращается сам id. */
    public static function reagentName(string $id): string
    {
        if (self::$reagentNames === null) {
            self::$reagentNames = Cache::remember('reagent_effect_names', 3600, fn () => Reagent::query()
                ->whereNotNull('upstream_id')->pluck('name', 'upstream_id')->all());
        }
        return self::$reagentNames[$id] ?? $id;
    }

    /**
     * Собирает эффекты реагента из всех источников без дублей.
     *
     * @return array{sections:array,summary:array,total:int}
     */
    public static function forReagent(Reagent $reagent): array
    {
        $extra = is_array($reagent->extra_data) ? $reagent->extra_data : [];
        $lines = [];
        foreach ((array) ($extra['verifiedMechanics'] ?? []) as $m) {
            $lines[] = is_array($m) ? (string) ($m['summary'] ?? $m['description'] ?? $m['text'] ?? '') : (string) $m;
        }
        // Поле effects содержит те же эффекты, склеенные через "; " и " · ", плюс служебные
        // добавки normalizeEffects ("Ботаника: …", "Эффект: …"), которые выводятся отдельно.
        $hasStructured = ! empty($extra['plantEffects']) || ! empty($extra['effectTags']);
        foreach (preg_split('/\s*(?:;|·|•|\R)\s*/u', (string) $reagent->effects) ?: [] as $piece) {
            if ($hasStructured && preg_match('/^(?:Ботаника|Эффект):/u', $piece)) continue;
            $lines[] = $piece;
        }
        return self::build($lines);
    }

    /** @param string[] $lines */
    public static function build(array $lines): array
    {
        $items = [];
        $seen = [];
        foreach ($lines as $line) {
            $parsed = self::parse((string) $line);
            if (! $parsed) continue;
            $key = mb_strtolower(preg_replace('/^\[[^\]]+\]\s*/u', '', $parsed['raw']).'|'.($parsed['path'] ?? ''));
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            if (! $parsed['known']) $parsed['section'] = 'unknown';
            $items[] = $parsed;
        }

        $sections = [];
        foreach (self::SECTIONS as $key => $title) {
            $group = array_values(array_filter($items, fn ($i) => $i['section'] === $key));
            if ($group) $sections[] = ['key' => $key, 'title' => $title, 'items' => $group];
        }

        $known = array_values(array_filter($items, fn ($i) => $i['known'] && $i['kind'] !== 'noise' && $i['section'] !== 'physics'));
        usort($known, fn ($a, $b) => (self::PRIORITY[$a['kind']] ?? 6) <=> (self::PRIORITY[$b['kind']] ?? 6));

        return ['sections' => $sections, 'summary' => self::chips($known), 'total' => count($items)];
    }

    /**
     * Короткие чипы для карточки каталога: «+0,1 Токсины», «−3 Ожоги», «+0,3 ед. Этанол».
     * Знак как в игре: урон прибавляется (+), лечение вычитает урон (−).
     *
     * @param array[] $items
     * @return array[] каждый элемент: chip, kind, tone, text, conditions, chance
     */
    private static function chips(array $items): array
    {
        $out = [];
        foreach ($items as $i) {
            $base = ['kind' => $i['kind'], 'tone' => $i['tone'], 'text' => $i['text'], 'conditions' => $i['conditions'], 'chance' => $i['chance']];
            if (in_array($i['kind'], ['damage', 'heal'], true) && $i['details']) {
                foreach ($i['details'] as $d) {
                    $sign = $d['mode'] === 'Deals' ? '+' : '−';
                    $out[] = ['chip' => $sign.self::num(abs($d['amount'])).' '.self::cap($d['label']),
                        'tone' => $d['mode'] === 'Deals' ? 'bad' : 'good'] + $base;
                }
                continue;
            }
            if ($i['kind'] === 'add' && $i['details']) {
                $d = $i['details'][0];
                $out[] = ['chip' => ($d['mode'] === 'Adds' ? '+' : '−').self::num($d['amount']).' ед. '.self::cap(self::reagentName($d['reagent'])), 'tone' => 'info'] + $base;
                continue;
            }
            $short = preg_split('/\.\s/u', $i['text'], 2)[0];
            if ($i['section'] === 'surface') {
                $short = 'Пол: '.mb_strtolower(mb_substr($short, 0, 1)).mb_substr($short, 1);
                if (! empty($i['details'][0]['value'])) $short .= ' '.$i['details'][0]['value'];
            } elseif ($i['section'] === 'contact') {
                $short = 'Контакт: '.mb_strtolower(mb_substr($short, 0, 1)).mb_substr($short, 1);
            }
            $out[] = ['chip' => $short] + $base;
        }
        return $out;
    }

    private static function cap(string $s): string
    {
        return mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1);
    }

    private const PLANT = [
        'PlantAdjustWater' => 'Вода', 'PlantAdjustNutrition' => 'Питательные вещества', 'PlantAdjustHealth' => 'Здоровье растения',
        'PlantAdjustWeeds' => 'Сорняки', 'PlantAdjustToxins' => 'Токсины растения', 'PlantAdjustPests' => 'Вредители',
        'PlantAdjustMutationLevel' => 'Уровень мутации', 'PlantAdjustMutationMod' => 'Модификатор мутации',
        'PlantAdjustPotency' => 'Потенция', 'PlantAffectGrowth' => 'Рост', 'PlantCryoxadone' => 'Омолаживает растение',
        'PlantDiethylamine' => 'Срок жизни и урожайность', 'RobustHarvest' => 'Потенция (Robust Harvest)',
        'PlantMutateChemicals' => 'Мутирует химический состав', 'PlantChangeTraits' => 'Изменяет признаки растения',
        'PlantDestroySeeds' => 'Уничтожает семена', 'PlantRestoreSeeds' => 'Восстанавливает семена', 'DnaImprint' => 'Отпечаток ДНК',
    ];

    /**
     * Эффекты на растения (из структурированного extra_data['plantEffects']).
     *
     * @return array[] каждый элемент: chip, tone, kind, raw
     */
    public static function plantEffects(Reagent $reagent): array
    {
        $extra = is_array($reagent->extra_data) ? $reagent->extra_data : [];
        $out = [];
        foreach ((array) ($extra['plantEffects'] ?? []) as $e) {
            if (is_string($e) && trim($e) !== '') {
                $out[] = ['chip' => $e, 'tone' => 'neutral', 'kind' => 'plant', 'raw' => $e];
                continue;
            }
            if (! is_array($e)) continue;
            $kind = (string) ($e['kind'] ?? '');
            $label = self::PLANT[$kind] ?? (string) ($e['label'] ?? $kind);
            $text = $label !== '' ? $label : (string) ($e['text'] ?? $e['summary'] ?? $e['description'] ?? '');
            if (trim($text) === '') continue;
            if (isset($e['amount']) && is_numeric($e['amount'])) {
                $text .= ' '.self::signed((float) $e['amount']);
            }
            // Хвост вида "(30%)" в исходном тексте — шанс, сохраняем.
            if (preg_match('/\(([0-9.]+)%\)/u', (string) ($e['text'] ?? ''), $m)) {
                $text .= ' ('.self::num((float) $m[1]).'%)';
            }
            $tone = in_array($e['tone'] ?? '', ['good', 'bad'], true) ? $e['tone'] : 'neutral';
            $out[] = ['chip' => $text, 'tone' => $tone, 'kind' => $kind, 'raw' => (string) ($e['text'] ?? '')];
        }
        return $out;
    }

    private static function num(float $n): string
    {
        $s = rtrim(rtrim(number_format($n, 4, ',', ''), '0'), ',');
        return $s === '' || $s === '-0' ? '0' : $s;
    }

    private static function signed(float $n): string
    {
        return ($n > 0 ? '+' : ($n < 0 ? '−' : '')).self::num(abs($n));
    }
}
