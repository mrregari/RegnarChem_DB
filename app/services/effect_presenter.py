from __future__ import annotations

from collections import defaultdict
from html import unescape
import re
from typing import Any


SECTIONS = {
    "ingest": "Эффекты при употреблении",
    "body": "Изменения здоровья и состояния персонажа",
    "contact": "Эффекты при контакте",
    "surface": "Воздействие на окружающую среду",
    "physics": "Физические свойства",
    "other": "Дополнительные игровые свойства",
    "unknown": "Эффекты без перевода (исходный текст)",
}
PATHS = {
    "Digestion": ("В желудке", "ingest"),
    "Bloodstream": ("В крови", "body"),
    "Respiration": ("При вдыхании", "body"),
    "Drink": ("Как напиток", "ingest"),
    "Food": ("Как еда", "ingest"),
    "Alcohol": ("Как алкоголь", "ingest"),
    "Medicine": ("Как лекарство", "body"),
    "Poison": ("Как яд", "body"),
    "Narcotic": ("Как наркотик", "body"),
    "Gas": ("Как газ", "body"),
    "Metabolites": ("Метаболиты", "body"),
    "Cryogenic": ("Криогенный обмен", "body"),
}
DAMAGE = {
    "Blunt": "тупой урон", "Slash": "режущий урон", "Piercing": "колющий урон",
    "Brute": "физический урон", "Burn": "ожоги", "Heat": "тепловой урон",
    "Cold": "холодовой урон", "Shock": "электрический урон", "Poison": "токсины",
    "Caustic": "едкий урон", "Asphyxiation": "удушье", "Bloodloss": "кровопотеря",
    "Radiation": "радиация", "Cellular": "клеточный урон", "Genetic": "генетический урон",
    "Structural": "структурный урон", "Airloss": "нехватка воздуха",
    "Dehydration": "обезвоживание",
}
SIMPLE = {
    "Satiate": "Насыщение", "Vomit": "Рвота", "Jitter": "Дрожь", "Drunk": "Опьянение",
    "Flammable": "Горючее вещество", "Electrocution": "Удар электрическим током",
    "Explosion": "Взрыв", "Oxygenates blood": "Насыщает кровь кислородом",
    "Cures disease": "Лечит болезнь", "Resets narcolepsy": "Сбрасывает нарколепсию",
    "Paralyze": "Паралич", "Polymorph": "Превращение (полиморф)",
    "ModifyBleed": "Изменяет кровотечение (значение не извлечено)",
    "ModifyKnockdown": "Изменяет время нахождения на земле (значение не извлечено)",
    "ModifyStatusEffect": "Изменяет игровой статус (какой именно — не извлечено)",
    "AmbientDrugFlavorText": "Показывает ощущения от препарата",
    "Toxic": "Токсичное воздействие",
    "MovespeedModifier": "Изменяет скорость передвижения (значение не извлечено)",
    "Addicting": "Вызывает привыкание", "CureZombieInfection": "Лечит зомби-инфекцию",
    "ModifyParalysis": "Изменяет паралич (значение не извлечено)",
    "TakeStaminaDamage": "Наносит урон выносливости (значение не извлечено)",
    "SuppressPain": "Подавляет боль", "RegenerateOrgan": "Регенерирует орган",
    "CleanBloodstream": "Очищает кровоток",
}
STATUS = {
    "Drowsiness": "Сонливость", "Stutter": "Заикание", "Jitter": "Дрожь",
    "Stun": "Оглушение", "KnockedDown": "Сбивание с ног", "SlowedDown": "Замедление",
    "Muted": "Немота", "ForcedSleep": "Принудительный сон", "Pacified": "Умиротворение",
    "SeeingRainbows": "Радужное зрение", "Drunk": "Опьянение",
    "RadioImmunity": "Невосприимчивость к радио", "TemporaryBlindness": "Временная слепота",
    "Adrenaline": "Адреналин",
}
EMOTE = {
    "Scream": "крик", "Cough": "кашель", "Sneeze": "чихание",
    "Laugh": "смех", "Cry": "плач", "Gasp": "вздох", "Yawn": "зевок",
}
MOB_STATE = {
    "Alive": "жив", "Dead": "мёртв", "Critical": "в критическом состоянии",
    "Invalid": "недопустимое",
}
PLANT = {
    "PlantAdjustWater": "Вода", "PlantAdjustNutrition": "Питательные вещества",
    "PlantAdjustHealth": "Здоровье растения", "PlantAdjustWeeds": "Сорняки",
    "PlantAdjustToxins": "Токсины растения", "PlantAdjustPests": "Вредители",
    "PlantAdjustMutationLevel": "Уровень мутации", "PlantAdjustMutationMod": "Модификатор мутации",
    "PlantAdjustPotency": "Потенция", "PlantAffectGrowth": "Рост",
    "PlantCryoxadone": "Омолаживает растение", "PlantDiethylamine": "Срок жизни и урожайность",
    "RobustHarvest": "Потенция (Robust Harvest)", "PlantMutateChemicals": "Мутирует химический состав",
    "PlantChangeTraits": "Изменяет признаки растения", "PlantDestroySeeds": "Уничтожает семена",
    "PlantRestoreSeeds": "Восстанавливает семена", "DnaImprint": "Отпечаток ДНК",
}
PRIORITY = {"damage": 1, "heal": 1, "temp": 2, "status": 3, "add": 4, "effect": 5, "misc": 6, "noise": 9}
DAMAGE_RE = re.compile(r"(Deals|Heals)\s+([A-Za-z]+)\s+(-?[0-9.]+)(\s*\(even\))?")


def num(value: float) -> str:
    text = f"{value:.4f}".rstrip("0").rstrip(".").replace(".", ",")
    return "0" if text in {"", "-0"} else text


def signed(value: float) -> str:
    prefix = "+" if value > 0 else ("−" if value < 0 else "")
    return prefix + num(abs(value))


def cap(value: str) -> str:
    return value[:1].upper() + value[1:]


def _condition_name(identifier: str, reagent_names: dict[str, str]) -> str:
    return "этого реагента" if identifier == "self" else reagent_names.get(identifier, identifier)


def _condition(raw: str, reagent_names: dict[str, str]) -> str | None:
    raw = raw.strip()
    if not raw:
        return None
    if raw == "MetabolizerTypeCondition":
        return "зависит от типа метаболизма"
    match = re.fullmatch(r"(\S+) in range ([0-9.]+)\.\.([0-9.]+)u", raw)
    if match:
        name = _condition_name(match[1], reagent_names)
        return f"{name} — от {num(float(match[2]))} до {num(float(match[3]))} ед."
    match = re.fullmatch(r"(\S+) ([<>]) ([0-9.]+)u", raw)
    if match:
        name = _condition_name(match[1], reagent_names)
        return f"{name} {'больше' if match[2] == '>' else 'меньше'} {num(float(match[3]))} ед."
    match = re.fullmatch(r"(\S+) present", raw)
    if match:
        return f"{_condition_name(match[1], reagent_names)} присутствует"
    match = re.fullmatch(r"body temp ([<>]) ([0-9.]+)K", raw)
    if match:
        return f"температура тела {'выше' if match[1] == '>' else 'ниже'} {num(float(match[2]))} K"
    match = re.fullmatch(r"mob state:\s*\[(.*)\]", raw)
    if match:
        values = [part.strip(" '\"") for part in match[1].split(",")]
        return "состояние: " + " / ".join(MOB_STATE.get(value, value) for value in values)
    return raw


def _item(raw: str) -> dict:
    return {
        "raw": raw, "section": "other", "path": None, "pathLabel": None,
        "kind": "misc", "text": "", "details": [], "conditions": [],
        "chance": None, "known": True, "tone": "neutral",
    }


def _surface(item: dict, body: str) -> dict:
    item["kind"] = "misc"
    match = re.fullmatch(r"Ignites spilled reagent(?:\s*\(x([0-9.]+)\s*temperature\))?", body, re.I)
    if match:
        item["text"] = "Воспламеняет разлитый реагент"
        if match[1]:
            value = "×" + num(float(match[1]))
            item["details"].append({"label": "Множитель температуры", "value": value})
            item["text"] += ". Множитель температуры: " + value
        item["tone"] = "bad"
    elif re.fullmatch(r"Extinguishes fires on wet tiles", body, re.I):
        item["text"] = "Тушит огонь на мокрых поверхностях"
    elif re.fullmatch(r"Cleans decals and puddles|CleanDecalsReaction.*", body, re.I):
        item["text"] = "Очищает следы и лужи"
    elif re.match(r"Slippery surface", body, re.I):
        item["text"] = "Делает поверхность скользкой"
    elif re.match(r"Sticky surface", body, re.I):
        item["text"] = "Делает поверхность липкой и замедляет движение"
    elif re.match(r"Spills pooled reagent", body, re.I):
        item["text"] = "Разливает накопленный реагент"
    elif re.match(r"CreateEntityTileReaction", body, re.I):
        item["text"] = "Создаёт объект на поверхности (подробности только в YAML игры)"
        item["kind"] = "noise"
    elif re.match(r"SpillIfPuddlePresentTileReaction", body, re.I):
        item["text"] = "Особая реакция разлива на лужи (подробности только в YAML игры)"
        item["kind"] = "noise"
    else:
        item["text"] = body
        item["known"] = False
    return item


def _contact(item: dict, body: str) -> dict:
    item["kind"] = "misc"
    if re.fullmatch(r"Ignites target|starts fire on target", body, re.I):
        item["text"] = "Поджигает цель"
        item["tone"] = "bad"
    elif re.fullmatch(r"Forces target emote", body, re.I):
        item["text"] = "Заставляет цель выполнить эмоцию"
    else:
        item["text"] = body
        item["known"] = False
    return item


def _reactive(item: dict, body: str) -> dict:
    mapping = {
        "Extinguish": "Тушит огонь на цели",
        "ExtinguishReaction": "Тушит огонь на цели",
        "HealthChange": "Изменяет здоровье цели (параметры в данных не извлечены)",
        "EvenHealthChange": "Равномерно изменяет здоровье цели (параметры в данных не извлечены)",
        "ModifyBleed": "Изменяет кровотечение цели (параметры в данных не извлечены)",
        "AdjustTemperature": "Изменяет температуру цели (параметры в данных не извлечены)",
        "ChemSterilizeSurgical": "Стерилизует хирургические инструменты",
        "HolyIgnite": "Поджигает нежить и сверхъестественных существ",
    }
    key = re.sub(r"\s*\[Touch\]\s*$", "", body).strip()
    if key in mapping:
        item["text"] = mapping[key]
    else:
        item["text"] = key
        item["known"] = False
    return item


def parse(raw: str, reagent_names: dict[str, str] | None = None) -> dict | None:
    reagent_names = reagent_names or {}
    line = unescape(re.sub(r"<[^>]*>", "", str(raw))).strip()
    line = re.sub(r"\s+", " ", line).strip(" \t\n\r•;·")
    if not line or re.fullmatch(r"(?:\[[^\]]+\]\s*)?(?:Effect|Эффект)\s*:?", line, re.I):
        return None

    item = _item(line)
    body = line
    match = re.match(r"^\[([^\]]+)\]\s*(.*)$", body)
    if match:
        path = match[1]
        item["path"] = path
        item["pathLabel"], item["section"] = PATHS.get(path, (path, "body"))
        body = match[2]

    body = re.sub(r"^Effect:\s*", "", body, flags=re.I)
    match = re.search(r"\s*@\s*([0-9.]+)\s*%\s*$", body)
    if match:
        item["chance"] = "шанс " + num(float(match[1])) + "%"
        body = body[:match.start()].strip()

    match = re.search(r"\s*\(if\s+(.+)\)\s*$", body, re.I)
    if match:
        raw_conditions = re.split(r",\s*(?![^\[]*\])", match[1])
        item["conditions"] = [
            value for part in raw_conditions
            if (value := _condition(part, reagent_names)) is not None
        ]
        body = body[:match.start()].strip()

    body = re.sub(r"\s*\[(?:Touch|Digestion)\]\s*$", "", body).strip()
    match = re.match(r"^Tile:\s*(.*)$", body, re.I)
    if match:
        item["section"] = "surface"
        return _surface(item, match[1].strip())
    match = re.match(r"^On touch:\s*(.*)$", body, re.I)
    if match:
        item["section"] = "contact"
        return _contact(item, match[1].strip())
    match = re.match(r"^Reactive:\s*(.*)$", body, re.I)
    if match:
        item["section"] = "contact"
        return _reactive(item, match[1].strip())
    match = re.match(r"^Phase change:\s*(.*)$", body, re.I)
    if match:
        item["section"] = "physics"
        item["text"] = re.sub(
            r"(melts|boils) at (-?[0-9.]+)K",
            lambda m: ("плавится при " if m[1].lower() == "melts" else "кипит при ") + num(float(m[2])) + " K",
            match[1],
            flags=re.I,
        )
        item["text"] = cap(item["text"])
        return item

    matches = list(DAMAGE_RE.finditer(body))
    residue = DAMAGE_RE.sub("", body).strip()
    if matches and not residue:
        dealt, healed = [], []
        for match in matches:
            label = DAMAGE.get(match[2], match[2])
            amount = float(match[3])
            entry = label + " " + num(amount) + (" (равномерно)" if match[4] else "")
            item["details"].append({"type": match[2], "label": label, "amount": amount, "mode": match[1]})
            (dealt if match[1] == "Deals" else healed).append(entry)
        parts = []
        if dealt:
            parts.append("Наносит: " + ", ".join(dealt))
        if healed:
            parts.append("Лечит: " + ", ".join(healed))
        item["text"] = ". ".join(parts)
        item["kind"] = "damage" if dealt else "heal"
        item["tone"] = "bad" if dealt else "good"
        return item

    match = re.fullmatch(r"(Adds|Removes)\s+([0-9.]+)u\s+(\S+)", body)
    if match:
        item["kind"] = "add"
        reagent = reagent_names.get(match[3], match[3])
        item["text"] = ("Добавляет " if match[1] == "Adds" else "Удаляет ") + num(float(match[2])) + " ед. " + reagent
        item["details"].append({"reagent": match[3], "name": reagent, "amount": float(match[2]), "mode": match[1]})
        return item
    match = re.fullmatch(r"(Thirst|Hunger)\s+x(-?[0-9.]+)", body)
    if match:
        item["kind"] = "effect"
        item["text"] = ("Жажда" if match[1] == "Thirst" else "Голод") + ": множитель ×" + num(float(match[2]))
        return item
    match = re.fullmatch(r"Temp\s+([+-]?[0-9.]+)", body)
    if match:
        item["kind"] = "temp"
        item["text"] = "Изменяет температуру тела: " + signed(float(match[1]))
        return item
    match = re.fullmatch(r"Bleed\s+([+-]?[0-9.]+)", body)
    if match:
        item["kind"] = "effect"
        item["text"] = "Кровотечение: " + signed(float(match[1]))
        return item
    match = re.fullmatch(r"Blood level\s+([+-]?[0-9.]+)", body)
    if match:
        item["kind"] = "effect"
        item["text"] = "Уровень крови: " + signed(float(match[1]))
        return item
    match = re.fullmatch(r"Speed\s+(.+)", body)
    if match:
        values = re.findall(r"(walk|sprint)=([0-9.]+)", match[1])
        if values:
            item["kind"] = "effect"
            item["text"] = "Скорость: " + ", ".join(
                ("ходьба" if mode == "walk" else "бег") + " ×" + num(float(value))
                for mode, value in values
            )
            return item
    match = re.fullmatch(r"Status:\s*(.+)", body)
    if match:
        name = match[1].strip()
        item["kind"] = "status"
        if name in STATUS:
            item["text"] = "Статус: " + STATUS[name]
        elif name in SIMPLE:
            item["text"] = SIMPLE[name]
        else:
            item["text"] = "Статус: " + name
            item["known"] = False
        return item
    match = re.fullmatch(r"Emote:\s*(\S+)", body)
    if match:
        item["kind"] = "effect"
        item["text"] = "Эмоция: " + EMOTE.get(match[1], match[1])
        item["known"] = match[1] in EMOTE
        return item
    match = re.fullmatch(r"Popup \(([^)]*)\):\s*(.+)", body)
    if match:
        item["kind"] = "misc"
        item["text"] = "Сообщение игроку" + ("" if match[1].strip() == "local" else " (" + match[1] + ")") + ": «" + match[2].strip() + "»"
        item["known"] = False
        return item
    if body in SIMPLE:
        item["text"] = SIMPLE[body]
        if body == "Vomit":
            item["tone"] = "bad"
        return item
    item["text"] = body
    item["known"] = False
    return item


def _chip(item: dict) -> list[dict]:
    base = {
        "kind": item["kind"], "tone": item["tone"], "text": item["text"],
        "conditions": item["conditions"], "chance": item["chance"],
    }
    if item["kind"] in {"damage", "heal"} and item["details"]:
        return [
            {
                "chip": ("+" if detail["mode"] == "Deals" else "−") + num(abs(detail["amount"])) + " " + cap(detail["label"]),
                "tone": "bad" if detail["mode"] == "Deals" else "good",
                **base,
            }
            for detail in item["details"]
        ]
    if item["kind"] == "add" and item["details"]:
        detail = item["details"][0]
        return [{
            "chip": ("+" if detail["mode"] == "Adds" else "−") + num(detail["amount"]) + " ед. " + cap(detail.get("name", item["text"])),
            "tone": "info",
            **base,
        }]
    short = re.split(r"\.\s", item["text"], maxsplit=1)[0]
    if item["section"] == "surface":
        short = "Пол: " + (short[:1].lower() + short[1:])
        if item["details"] and item["details"][0].get("value"):
            short += " " + item["details"][0]["value"]
    elif item["section"] == "contact":
        short = "Контакт: " + (short[:1].lower() + short[1:])
    return [{"chip": short, **base}]


def build(lines: list[str], reagent_names: dict[str, str] | None = None) -> dict:
    reagent_names = reagent_names or {}
    items = []
    seen = set()
    for line in lines:
        parsed = parse(str(line), reagent_names)
        if not parsed:
            continue
        key = (re.sub(r"^\[[^\]]+\]\s*", "", parsed["raw"]).casefold() + "|" + (parsed["path"] or ""))
        if key in seen:
            continue
        seen.add(key)
        if not parsed["known"]:
            parsed["section"] = "unknown"
        items.append(parsed)

    sections = []
    for key, title in SECTIONS.items():
        group = [item for item in items if item["section"] == key]
        if group:
            sections.append({"key": key, "title": title, "items": group})
    known = [
        item for item in items
        if item["known"] and item["kind"] != "noise" and item["section"] != "physics"
    ]
    known.sort(key=lambda item: PRIORITY.get(item["kind"], 6))
    summary = [chip for item in known for chip in _chip(item)]
    return {"sections": sections, "summary": summary, "total": len(items)}


def for_reagent(reagent: Any, reagent_names: dict[str, str] | None = None) -> dict:
    extra = getattr(reagent, "extra_data", None)
    extra = extra if isinstance(extra, dict) else {}
    names = reagent_names or {}
    lines = []
    verified = extra.get("verifiedMechanics", [])
    if isinstance(verified, list):
        for mechanic in verified:
            if isinstance(mechanic, dict):
                lines.append(str(mechanic.get("summary") or mechanic.get("description") or mechanic.get("text") or ""))
            else:
                lines.append(str(mechanic))
    structured = bool(extra.get("plantEffects") or extra.get("effectTags"))
    effects = getattr(reagent, "effects", None) or ""
    if isinstance(effects, str):
        for piece in re.split(r"\s*(?:;|·|•|\n)\s*", effects):
            if structured and re.match(r"^(?:Ботаника|Эффект):", piece):
                continue
            lines.append(piece)
    result = build(lines, names)
    result["plant_effects"] = plant_effects(reagent)
    return result


def plant_effects(reagent: Any) -> list[dict]:
    extra = getattr(reagent, "extra_data", None)
    extra = extra if isinstance(extra, dict) else {}
    output = []
    entries = extra.get("plantEffects", [])
    if not isinstance(entries, list):
        return output
    for entry in entries:
        if isinstance(entry, str) and entry.strip():
            output.append({"chip": entry, "tone": "neutral", "kind": "plant", "raw": entry})
            continue
        if not isinstance(entry, dict):
            continue
        kind = str(entry.get("kind") or "")
        label = PLANT.get(kind) or str(entry.get("label") or kind)
        text = label or str(entry.get("text") or entry.get("summary") or entry.get("description") or "")
        if not text.strip():
            continue
        amount = entry.get("amount")
        if isinstance(amount, (int, float)):
            text += " " + signed(float(amount))
        chance_match = re.search(r"\(([0-9.]+)%\)", str(entry.get("text") or ""))
        if chance_match:
            text += " (" + num(float(chance_match[1])) + "%)"
        tone = entry.get("tone") if entry.get("tone") in {"good", "bad"} else "neutral"
        output.append({"chip": text, "tone": tone, "kind": kind, "raw": str(entry.get("text") or "")})
    return output
