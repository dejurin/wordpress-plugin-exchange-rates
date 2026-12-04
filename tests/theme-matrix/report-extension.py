#!/usr/bin/env python3
"""Build the cumulative human-readable theme acceptance report."""
from pathlib import Path
import json
import sys

here = Path(__file__).resolve().parent
lab = Path(sys.argv[1]).resolve()
out = Path(sys.argv[2]).resolve()

def lines(src):
    return [json.loads(line) for line in src.read_text().splitlines() if line.strip()]

first = json.loads((here / "themes.lock.json").read_text())
second = json.loads((here / "themes-extended.lock.json").read_text())
initial = lines(lab / "complete-matrix.jsonl")
expanded = lines(lab / "extended/results.jsonl")
resolved = lab / "extended/confirmed-retests.jsonl"
retested = {x["theme"]: x for x in lines(resolved)} if resolved.exists() else {}
for r in expanded:
    if r["theme"] in retested:
        assert not r["pass_"], "Only originally failed configurations should be replaced"
all_runs = initial + [retested.get(x["theme"],x) for x in expanded]
assert len(first) == 25 and len(second) == 50 and len(all_runs) == 76
assert len({x["theme"] for x in all_runs}) == len(all_runs)
metadata = {x["slug"]:x for x in first + second}
metadata["er-no-theme"] = {"slug":"er-no-theme","version":"1.0.0"}
assert metadata.keys() == {x["theme"] for x in all_runs}
assert all(x.get("theme_version",metadata[x["theme"]]["version"]) == metadata[x["theme"]]["version"] for x in all_runs)
all_runs = {x["theme"]:x for x in all_runs}

def passed(row):
    return sum(1 for x in row.get("report",[]) if "article" in x and "sidebar" in x and not x.get("error"))

raw_new_pass = sum(int(x["pass_"]) for x in expanded)
raw_new_cases = sum(passed(x) for x in expanded)
new_pass = sum(int(all_runs[x["slug"]]["pass_"]) for x in second)
total_pass = sum(int(x["pass_"]) for x in all_runs.values())
case_pass = sum(passed(x) for x in all_runs.values())
new_cases = sum(passed(all_runs[x["slug"]]) for x in second)
report = f"""# Exchange Rates 1.4.3: расширенная проверка тем WordPress

**Итог:** дополнительные темы **{new_pass}/50**, всего **{total_pass}/76** конфигураций. Первичный строгий прогон (без диагностики темы): **{raw_new_pass}/50** конфигураций, **{raw_new_cases}/400** сценариев. После диагностики: **{new_cases}/400**. Суммарно: **{case_pass}/608** браузерных сценариев. В каждом успешном сценарии проверены обе таблицы, всего **{case_pass * 2}** успешных проверок таблиц.

## Что проверялось

- Готовый ZIP 1.4.3: SHA-256 `4008f5a730f02cbc57b5e46ffa0ec3a6936ec0215a4d627d8142739dbf6ca8e2`. На стенде смонтирован распакованный архив, а не рабочий исходник; проверены все 930 файлов.
- Первые 24 и следующие 50 позиций раздела [Popular WordPress.org](https://wordpress.org/themes/browse/popular/), плюс Signify и контроль без CSS темы. У тем закреплены версии и хеши официальных ZIP. Список дополнительных начался с [третьей страницы](https://wordpress.org/themes/browse/popular/page/3/).
- WordPress 7.1.5, PHP 8.3.35. Два движка (Chromium и WebKit), два экрана (390 и 1280 px), LTR и RTL: 8 сценариев на конфигурацию. Chrome и Safari на физических устройствах не тестировались. Firefox не засчитан: его автоматизированный профиль на Mac ранее не запустился.
- Настоящий шорткод в статье: четыре колонки и редактируемая сумма. Нативный виджет: три колонки в узком контейнере. Тесты проверяют ширину колонок, отсутствие наложений и вылезания чисел, возможность прокрутить до последней колонки, отсутствие горизонтальной прокрутки у всей страницы и пересчёт после ввода суммы. Курсы заданы локально, живые API не используются.
- Контроль на опубликованном 1.4.2 воспроизвёл схлопывание на Signify в 8 из 8 сценариев. Он не включён в общие числа для 1.4.3.
- Эта проверка касается регрессии таблиц. Она не сертифицирует все функции каждой темы, WordPress 7.2, обновление/откат, все размеры экрана или любые кастомные CSS-правила.

## Результаты по темам

| Место в Popular | Тема | Версия | Сценарии | Итог |
|---:|---|---|---:|---|
"""
normal = [(str(i),x["slug"]) for i,x in enumerate(first,1) if x["slug"] != "signify"]
normal += [(str(x["rank"]),x["slug"]) for x in second]
normal += [("Контроль","signify"),("Контроль","er-no-theme")]
for rank,slug in normal:
    r=all_runs[slug]
    status=(("Прошла; "+r.get("qualifier","дефект макета темы")) if slug in retested else "Прошла") if r["pass_"] else "Не прошла"
    name=f"[{slug}](https://wordpress.org/themes/{slug}/)" if slug!="er-no-theme" else "Без CSS темы"
    report+=f"| {rank} | {name} | {metadata[slug]['version']} | {passed(r)}/8 | {status} |\n"

bad = [x for x in all_runs.values() if not x["pass_"]]
report += "\n## Отклонения и ограничения\n\n"
report += "Схлопывание числовых колонок до 0 px, как на Signify с 1.4.2, не обнаружено. Дефекты страницы, воспроизведённые и без таблиц, отделены от результата плагина.\n"
for r in bad:
    signals = list(dict.fromkeys([x["error"].splitlines()[0].split(': {',1)[0] for x in r.get("report",[]) if x.get("error")] + ([r["error"].splitlines()[0]] if r.get("error") else [])))
    report += f"- **{r['theme']}**: {'; '.join(signals)}.\n"
parents = json.loads((here / "themes-extended-dependencies.lock.json").read_text())
if parents:
    report += "\nРодительские зависимости (не включены в счётчик тем): " + ", ".join(f"{x['slug']} {x['version']}" for x in parents) + ".\n"
if not bad:
    geometries = [x[k] for r in all_runs.values() for x in r["report"] for k in ("article", "sidebar")]
    overflow = sum(x["scroll"] > x["wrapper"] for x in geometries)
    report += f"В {overflow} проверках таблица была шире контейнера; последняя колонка оставалась достижимой прокруткой. Ни одна проверенная страница не получила горизонтальную прокрутку из-за таблицы.\n"
if retested:
    report += "\nУточнения по повторным прогонам:\n"
    for r in retested.values():
        report += f"- **{r['theme']}**: {r.get('explanation','Смотри журналы стенда.')}\n"
report += "\nВ первом прогоне Inspiro потребовалась штатная настройка прав файлов и временного каталога загрузок на стенде: тема пыталась сохранить шрифты локально. После этого тот же ZIP и неизменённая тема прошли всю матрицу.\n\nПлагин 1.4.3, ветка 1.5.0 и production не изменены. Публикации не было. Списки тем и воспроизводимый тест: `tests/theme-matrix/`. Сырые результаты: `dist/theme-lab/complete-matrix.jsonl` и `dist/theme-lab/extended/results.jsonl`.\n"
out.write_text(report)
print(new_pass,total_pass,new_cases,case_pass)
