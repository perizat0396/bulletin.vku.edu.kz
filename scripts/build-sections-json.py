# -*- coding: utf-8 -*-
"""Собирает scripts/sections.json из docs/sections.md - единственного источника правды
по разделам. Запуск: python scripts/build-sections-json.py"""
import json, re, os
root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
md = open(os.path.join(root, 'docs', 'sections.md'), encoding='utf-8').read()
md = md.split('## Опечатки')[0]  # таблицу опечаток не парсим

SERIES = {
  'TFM': {'path': 'tfm', 'title': {
     'ru': 'Технические и физико-математические науки',
     'kk': 'Техникалық және физика-математика ғылымдары',
     'en': 'Technical and Physical-Mathematical Sciences'}},
  'NAT': {'path': 'nat', 'title': {
     'ru': 'Естественные науки',
     'kk': 'Жаратылыстану ғылымдары',
     'en': 'Natural Sciences'}},
  'PP':  {'path': 'pp', 'title': {
     'ru': 'Психолого-педагогические науки',
     'kk': 'Психологиялық-педагогикалық ғылымдар',
     'en': 'Psychological and Pedagogical Sciences'}},
  'SH':  {'path': 'sh', 'title': {
     'ru': 'Социально-гуманитарные науки',
     'kk': 'Әлеуметтік-гуманитарлық ғылымдар',
     'en': 'Social and Humanities Sciences'}},
  'EL':  {'path': 'el', 'title': {
     'ru': 'Экономические и юридические науки',
     'kk': 'Экономикалық және заң ғылымдары',
     'en': 'Economic and Legal Sciences'}},
}
# Опечатки ТЗ, исправляем при заведении в OJS
FIX = {
  ('TFM2','ru'): ('Теоретичсекая', 'Теоретическая'),
  ('NAT3','kk'): ('климатологи', 'климатология'),
}

rows = re.findall(r'^\|\s*((?:TFM|NAT|PP|SH|EL)\d)\s*\|([^|]+)\|([^|]+)\|([^|]+)\|', md, re.M)
assert len(rows) == 30, 'ожидалось 30 разделов, найдено %d' % len(rows)

out = {'journalPath': 'vestnik', 'series': []}
for code, meta in SERIES.items():
    s = {'code': code, 'path': meta['path'], 'title': meta['title'], 'sections': []}
    for ab, ru, kk, en in rows:
        if not ab.startswith(code):
            continue
        t = {'ru': ru.strip(), 'kk': kk.strip(), 'en': en.strip()}
        for (c, loc), (bad, good) in FIX.items():
            if c == ab:
                t[loc] = t[loc].replace(bad, good)
        s['sections'].append({'abbrev': ab, 'title': t})
    assert len(s['sections']) == 6, code
    out['series'].append(s)

p = os.path.join(root, 'scripts', 'sections.json')
with open(p, 'w', encoding='utf-8') as f:
    json.dump(out, f, ensure_ascii=False, indent=1)
print('записано', p, '- серий:', len(out['series']), 'разделов:', sum(len(s['sections']) for s in out['series']))
