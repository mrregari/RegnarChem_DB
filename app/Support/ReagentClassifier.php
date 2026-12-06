<?php

namespace App\Support;

use App\Models\Reagent;

/** Классификация импортированных игровых данных SS14 без изменения записей. */
final class ReagentClassifier
{
    private const LABELS = [
        'medicine' => 'Медицина',
        'toxins' => 'Токсины и вредные эффекты',
        'narcotics' => 'Наркотики',
        'food' => 'Пища и напитки',
        'chemistry' => 'Химия',
        'biology' => 'Биология',
        'botany' => 'Ботаника',
        'cleaning' => 'Очистка',
        'materials' => 'Материалы',
        'pyrotechnics' => 'Пиротехнические свойства',
        'gases' => 'Газы',
        'other' => 'Прочее',
        'unknown' => 'Назначение не определено',
    ];

    // Явные метаданные группы и категории из categorize_reagent().
    // Это общие категории источника, а не доказательство конкретного эффекта.
    private const SOURCE_PURPOSES = [
        'medicine' => 'medicine', 'медицина' => 'medicine',
        'toxins' => 'toxins', 'токсины' => 'toxins',
        'narcotic' => 'narcotics', 'narcotics' => 'narcotics', 'наркотики' => 'narcotics',
        'food' => 'food', 'food & condiments' => 'food',
        'drink' => 'food', 'drinks' => 'food', 'drinks (alcoholic)' => 'food',
        'drinks (non-alc)' => 'food', 'alcohol' => 'food',
        'пища и напитки' => 'food',
        'elements' => 'chemistry', 'chemicals' => 'chemistry', 'химия' => 'chemistry',
        'biological' => 'biology', 'биология' => 'biology',
        'botany' => 'botany', 'ботаника' => 'botany',
        'cleaning' => 'cleaning', 'очистка' => 'cleaning',
        'materials' => 'materials', 'материалы' => 'materials',
        'pyrotechnic' => 'pyrotechnics', 'pyrotechnics' => 'pyrotechnics',
        'gases' => 'gases', 'газы' => 'gases', 'gas' => 'gases',
        'fun' => 'other',
    ];

    public static function labels(): array
    {
        return self::LABELS;
    }

    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }

    /** @return array<string, string> Ключи и названия назначений в порядке отображения. */
    public static function classify(Reagent $reagent): array
    {
        $extra = is_array($reagent->extra_data) ? $reagent->extra_data : [];
        $purposes = [];
        $add = static function (string $purpose) use (&$purposes): void {
            $purposes[$purpose] = true;
        };

        foreach ([$reagent->category?->name, $extra['group'] ?? null] as $source) {
            if (is_string($source)) {
                $purpose = self::SOURCE_PURPOSES[mb_strtolower(trim($source))] ?? null;
                if ($purpose !== null) {
                    $add($purpose);
                }
            }
        }

        // Экстрактор использует направленные теги HealthChange. Не определяем
        // лечение по неоднозначным тегам blood, bleed или temperature.
        foreach ((array) ($extra['effectTags'] ?? []) as $tag) {
            if (! is_string($tag)) {
                continue;
            }
            $tag = mb_strtolower(trim($tag));
            if (preg_match('/^heals:[a-z][a-z0-9_]*$/D', $tag) || $tag === 'cure') {
                $add('medicine');
            } elseif (preg_match('/^deals:[a-z][a-z0-9_]*$/D', $tag) || $tag === 'paralyze') {
                $add('toxins');
            } elseif (in_array($tag, ['hunger', 'thirst'], true)) {
                $add('food');
            } elseif (in_array($tag, ['explosion', 'flammable'], true)) {
                $add('pyrotechnics');
            }
        }

        // Digestion/Bloodstream/Respiration — пути воздействия, а не назначения.
        foreach ((array) ($extra['metabolismPaths'] ?? []) as $path) {
            if (! is_string($path)) {
                continue;
            }
            $purpose = self::SOURCE_PURPOSES[mb_strtolower(trim($path))] ?? null;
            if (in_array($purpose, ['medicine', 'toxins', 'narcotics', 'food', 'gases'], true)) {
                $add($purpose);
            }
            if (mb_strtolower(trim($path)) === 'poison') {
                $add('toxins');
            }
        }

        foreach ((array) ($extra['plantEffects'] ?? []) as $effect) {
            if ((is_string($effect) && trim($effect) !== '') || (is_array($effect) && $effect !== [])) {
                $add('botany');
                break;
            }
        }

        // Распознаём только известные описания игровых механик. Не классифицируем по
        // названию, свободному описанию или названию реагента внутри условия.
        $mechanics = (array) ($extra['verifiedMechanics'] ?? []);
        foreach (preg_split('/\s*(?:;|·|•|\R)\s*/u', (string) $reagent->effects) ?: [] as $line) {
            $mechanics[] = $line;
        }
        foreach ($mechanics as $mechanic) {
            if (is_array($mechanic)) {
                $mechanic = $mechanic['summary'] ?? $mechanic['description'] ?? $mechanic['text'] ?? null;
            }
            if (! is_string($mechanic)) {
                continue;
            }
            $body = trim((string) preg_replace('/^\[[^\]]+\]\s*/u', '', trim($mechanic)));
            $body = trim((string) preg_replace('/\s*\(if\b.*$/iu', '', $body));
            $body = trim((string) preg_replace('/\s*@\s*[0-9.]+\s*%\s*$/u', '', $body));
            if (preg_match('/^(?:(?:Deals|Heals)\s+[A-Za-z]+\s+-?\d+(?:\.\d+)?(?:\s*\(even\))?\s*)+$/uD', $body)) {
                preg_match_all('/(Deals|Heals)\s+[A-Za-z]+\s+(-?\d+(?:\.\d+)?)/u', $body, $matches, PREG_SET_ORDER);
                foreach ($matches as $match) {
                    if ((float) $match[2] > 0) {
                        $add($match[1] === 'Heals' ? 'medicine' : 'toxins');
                    }
                }
            }
            $effect = mb_strtolower(trim((string) preg_replace('/^Effect:\s*/i', '', $body)));
            if (in_array($effect, ['oxygenates blood', 'cures disease', 'curezombieinfection', 'regenerateorgan', 'suppresspain'], true)) {
                $add('medicine');
            } elseif (in_array($effect, ['toxic', 'paralyze'], true)) {
                $add('toxins');
            } elseif ($effect === 'satiate') {
                $add('food');
            } elseif (in_array($effect, ['ambientdrugflavortext', 'addicting'], true)) {
                $add('narcotics');
            } elseif (in_array($effect, ['explosion', 'flammable'], true)) {
                $add('pyrotechnics');
            }
        }

        // Общая группа Other и нераспознанные данные не подтверждают назначение.
        // Отсутствие назначения не означает удаление или исключение из синтеза.
        return $purposes === [] ? ['unknown' => self::LABELS['unknown']] : array_intersect_key(self::LABELS, $purposes);
    }
}
