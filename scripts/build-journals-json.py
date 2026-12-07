# -*- coding: utf-8 -*-
"""Собирает journals.json из существующих 30 разделов в sections.json.

Названия журналов рабочие: перед публикацией их нужно сверить с учредителем и
записями ISSN. Не присваивайте техническому журналу чужой ISSN.
"""
import json
from pathlib import Path

scripts = Path(__file__).resolve().parent
source = json.loads((scripts / 'sections.json').read_text(encoding='utf-8'))
expected = {'TFM', 'NAT', 'PP', 'SH', 'EL'}
assert {row['code'] for row in source['series']} == expected

# Print ISSN из исследования прошлого чата; Online ISSN пока не установлены.
print_issn = {
    'TFM': None,
    'NAT': '2957-6415',
    'PP': '2959-0337',
    'SH': '2957-6407',
    'EL': '2958-6240',
}

# Редакционные адреса из первого ТЗ. NAT повторяет TFM в оригинале;
# перед запуском внешней почты этот адрес нужно подтвердить у заказчика.
contact_email = {
    'TFM': 'vestnik_TPM@vku.edu.kz',
    'NAT': 'vestnik_TPM@vku.edu.kz',
    'PP': 'vestnik_PP@vku.edu.kz',
    'SH': 'vestnik_SSH@vku.edu.kz',
    'EL': 'vestnik_EL@vku.edu.kz',
}

journals = []
for series in source['series']:
    code = series['code']
    assert len(series['sections']) == 6, code
    title = series['title']
    journals.append({
        'code': code,
        'path': series['path'],
        'name': {
            'ru': f'Вестник ВКУ имени С. Аманжолова. Серия «{title["ru"]}»',
            'kk': f'С. Аманжолов атындағы ШҚУ Хабаршысы. «{title["kk"]}» сериясы',
            'en': f'Bulletin of S. Amanzholov EKU. {title["en"]} Series',
        },
        # Аббревиатура - латинский код серии, одинаковый во всех языках.
        'acronym': {locale: code for locale in ('ru', 'kk', 'en')},
        'printIssn': print_issn[code],
        'contactEmail': contact_email[code],
        'sections': series['sections'],
    })

assert len({row['path'] for row in journals}) == 5
assert len({section['abbrev'] for row in journals for section in row['sections']}) == 30
# Префикс DOI выдан университету один на все издания, страна и издатель тоже
# общие - поэтому они лежат отдельными блоками, а не у каждого журнала.
data = {
    'doi': {
        'prefix': '10.31551',
        'registrationAgency': 'crossrefplugin',
    },
    'common': {
        'country': 'KZ',
        'publisherInstitution': 'НАО «Восточно-Казахстанский университет имени Сарсена Аманжолова»',
        # Настройка publisherInstitution в OJS одна на все языки, поэтому для
        # страниц держим название отдельно на трёх.
        'publisherNames': {
            'ru': 'НАО «Восточно-Казахстанский университет имени Сарсена Аманжолова»',
            'kk': '«Сәрсен Аманжолов атындағы Шығыс Қазақстан университеті» КеАҚ',
            'en': 'Sarsen Amanzholov East Kazakhstan University (NJSC)',
        },
        # 0 - открытый доступ. Иначе OJS считает журнал подписным и предлагает
        # читателю купить статью.
        'publishingMode': '0',
        # Объявления редакции: пункт меню и блок на главной. Без включения
        # раздел не появляется ни в интерфейсе редакции, ни на сайте.
        'enableAnnouncements': '1',
        'numAnnouncementsHomepage': '3',
        # Ключевые слова обязательны: их требует контрольный список подачи.
        # OJS проверяет только язык материала, остальные языки - на редакции.
        'keywords': 'require',
    },
    # Модули, которые должны быть включены в каждом журнале. В OJS модули
    # включаются на уровне журнала, а не всей установки.
    'plugins': [
        # «Как цитировать» со стилями и экспортом ссылки.
        'citationstylelanguageplugin',
        # Наши правила журнала: не больше пяти авторов, подсказки редакции.
        'vestnikrulesplugin',
    ],
    # Настройки модулей, одинаковые во всех журналах.
    'pluginSettings': {
        'webfeedplugin': {
            # Ссылки на ленты RSS и Atom в заголовке каждой страницы,
            # а не только на главной.
            'displayPage': 'all',
        },
    },
    'journals': journals,
}

output = scripts / 'journals.json'
output.write_text(json.dumps(data, ensure_ascii=False, indent=2) + '\n', encoding='utf-8', newline='\n')
print(f'Записано {output}: {len(journals)} журналов, 30 разделов')
