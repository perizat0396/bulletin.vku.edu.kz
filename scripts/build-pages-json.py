# -*- coding: utf-8 -*-
"""Собирает scripts/pages.json - тексты страниц из ТЗ на трёх языках, переведённые в HTML.
Границы блоков заданы номерами строк в docs/tz/vestnik-instrukciya.txt."""
import json, os, html
root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
src = open(os.path.join(root,'docs','tz','vestnik-instrukciya.txt'), encoding='utf-8').read().split('\n')

def block(a, b):
    return [l.strip() for l in src[a-1:b] if l.strip()]

def to_html(lines):
    """Строки ТЗ -> HTML. Строки, заканчивающиеся на ';', собираются в список;
    короткая строка без точки на конце считается подзаголовком."""
    out, buf = [], []
    def flush():
        if buf:
            out.append('<ul>' + ''.join('<li>%s</li>' % html.escape(x.rstrip(';.')) for x in buf) + '</ul>')
            buf.clear()
    for i, line in enumerate(lines):
        line = line.lstrip('* ').strip()
        if not line or set(line) <= set('-- '):
            flush(); continue
        if line.endswith(';'):
            buf.append(line); continue
        if buf:                      # завершающая строка перечня
            buf.append(line); flush(); continue
        if len(line) < 90 and not line.endswith('.') and not line.endswith(':'):
            out.append('<h3>%s</h3>' % html.escape(line))
        else:
            out.append('<p>%s</p>' % html.escape(line))
    flush()
    # Длинное тире из текстовой копии ТЗ заменяем дефисом.
    return ''.join(out).replace(chr(0x2014), '-')

RANGES = {
 'about':      {'ru': (6, 62),   'kk': (65, 119),  'en': (121, 173)},
 'peerReview': {'ru': (176, 205),'en': (207, 236), 'kk': (238, 267)},
 'ethics':     {'ru': (269, 297),'en': (299, 327), 'kk': (329, 357)},
 'registration':{'ru': (359, 369),'kk': (370, 380),'en': (381, 391)},
 'authors':    {'ru': (393, 625),'en': (628, 856), 'kk': (859, 1089)},
}
blocks = {k: {loc: block(*r) for loc, r in v.items()} for k, v in RANGES.items()}

# страховка от съехавших границ
assert blocks['about']['ru'][0].startswith('Научный журнал')
assert blocks['peerReview']['ru'][0].startswith('Порядок рецензирования')
assert blocks['ethics']['en'][0].startswith('Publication Ethics')
assert blocks['authors']['kk'][0].startswith('Авторларға')
assert 'бес' in blocks['authors']['kk'][-1]

# Реквизиты из раздела «Контактная информация» ТЗ. Не выводим имена и
# телефон редакции: в исходнике вместо них стоят прочерки.
footer_labels = {
 'ru': ('Редакция журнала', 'Издательство «Берел»', 'Адрес', 'Телефон'),
 'kk': ('Журнал редакциясы', '«Берел» баспасы', 'Мекенжайы', 'Телефон'),
 'en': ('Journal editorial office', 'Berel Publishing House', 'Address', 'Phone'),
}
editorial_addresses = {
 'ru': '070002, г. Усть-Каменогорск, ул. Казахстан, 55, учебный корпус № 5',
 'kk': '070002, Өскемен қ., Қазақстан к-сі, 55, № 5 оқу корпусы',
 'en': '070002, Ust-Kamenogorsk, 55 Kazakhstan Street, Academic Building No. 5',
}
publisher_addresses = {
 'ru': 'г. Усть-Каменогорск, ул. 30-й Гвардейской дивизии, 42',
 'kk': 'Өскемен қаласы, 30-шы Гвардиялық дивизия көшесі, 42',
 'en': '42, 30th Guards Division Street, Ust-Kamenogorsk',
}

def footer(loc):
    editorial, publisher, address, phone = map(html.escape, footer_labels[loc])
    return (
        '<div class="vestnik_footer">'
        f'<div><strong>{editorial}</strong><p>{address}: {html.escape(editorial_addresses[loc])}</p></div>'
        f'<div><strong>{publisher}</strong><p>{address}: {html.escape(publisher_addresses[loc])}</p>'
        f'<p>{phone}: +7 (7232) 540-480</p>'
        '<p><a href="mailto:izdatelstvo@vkgu.kz">izdatelstvo@vkgu.kz</a></p></div>'
        '</div>'
    )

data = {
 'journalPath': 'vestnik',
 'context': {
   'description': {loc: '<p>%s</p>' % html.escape(b[1]) for loc, b in blocks['about'].items()},
   'about':       {loc: to_html(b) for loc, b in blocks['about'].items()},
   'authorGuidelines': {loc: to_html(b[1:]) for loc, b in blocks['authors'].items()},
   'mailingAddress': {
      'ru': '070002, г. Усть-Каменогорск, ул. Казахстан, 55, учебный корпус № 5',
      'kk': '070002, Өскемен қ., Қазақстан к-сі, 55, № 5 оқу корпусы',
      'en': '070002, Ust-Kamenogorsk, 55 Kazakhstan Street, Academic Building No. 5'},
   'pageFooter': {loc: footer(loc) for loc in ('ru', 'kk', 'en')},
 },
 'staticPages': [
   {'path': 'peer-review',
    'title': {'ru':'Порядок рецензирования статей','en':'Article Peer Review Procedure','kk':'Мақалаларды рецензиялау тәртібі'},
    'content': {loc: to_html(b[1:]) for loc, b in blocks['peerReview'].items()}},
   {'path': 'publication-ethics',
    'title': {'ru':'Публикационная этика','en':'Publication Ethics','kk':'Публикациялық этика'},
    'content': {loc: to_html(b[1:]) for loc, b in blocks['ethics'].items()}},
   {'path': 'registration-data',
    'title': {'ru':'Регистрационные данные','en':'Registration data','kk':'Тіркелу деректері'},
    'content': {loc: to_html(b[1:]) for loc, b in blocks['registration'].items()}},
 ]
}
p = os.path.join(root,'scripts','pages.json')
json.dump(data, open(p,'w',encoding='utf-8'), ensure_ascii=False, indent=1)
sizes = {k: len(v['content']['ru']) for k, v in zip([s['path'] for s in data['staticPages']], data['staticPages'])}
print('записано', p)
print('about ru:', len(data['context']['about']['ru']), 'симв., authorGuidelines ru:', len(data['context']['authorGuidelines']['ru']), 'симв.')
print('страницы:', sizes)
