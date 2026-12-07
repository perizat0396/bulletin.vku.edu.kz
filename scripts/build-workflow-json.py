# -*- coding: utf-8 -*-
"""Собирает scripts/workflow.json из текста ТЗ (docs/tz/vestnik-instrukciya.txt):
критерии рецензирования и заявление о конфиденциальности берём дословно."""
import json, os
root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
lines = open(os.path.join(root,'docs','tz','vestnik-instrukciya.txt'), encoding='utf-8').read().split('\n')
L = lambda n: lines[n-1].strip().rstrip(';').strip()

crit_ru = [L(n) for n in range(189,197)]
crit_en = [L(n) for n in range(220,228)]
crit_kk = [L(n) for n in range(251,259)]
assert len(crit_ru)==len(crit_en)==len(crit_kk)==8, 'ожидалось по 8 критериев'
assert 'актуальность' in crit_ru[0] and 'relevance' in crit_en[0].lower(), 'сместились строки ТЗ'

privacy = {'ru': L(40), 'kk': L(98), 'en': L(152)}
assert privacy['ru'].startswith('Научный журнал') and privacy['en'].startswith('The scientific journal')

data = {
 "journalPath": "vestnik",
 "settings": {
   "defaultReviewMode": 2,
   "numWeeksPerReview": 4,
   "numWeeksPerResponse": 2,
   "numReviewsPerSubmission": 2,
   "privacyStatement": {k: '<p>%s</p>' % v for k, v in privacy.items()}
 },
 "checklist": {
  "ru": ["Статья не публиковалась ранее и не находится на рассмотрении в другом журнале.",
         "Файл статьи в формате DOCX или RTF, объём 10–15 страниц, оформление по требованиям журнала.",
         "Приложена PDF-версия статьи.",
         "Название, аннотация (200–300 слов) и ключевые слова (6–8) приведены на казахском, русском и английском языках.",
         "Список литературы оформлен по APA 7th edition и продублирован латиницей.",
         "Для магистрантов и докторантов приложена рекомендация научного руководителя.",
         "Число соавторов не превышает пяти.",
         "Автор не публиковался в предыдущем номере журнала."],
  "en": ["The submission has not been previously published, nor is it before another journal for consideration.",
         "The manuscript file is in DOCX or RTF format, 10–15 pages, formatted to the journal's requirements.",
         "A PDF version of the manuscript is attached.",
         "Title, abstract (200–300 words) and keywords (6–8) are provided in Kazakh, Russian and English.",
         "References follow APA 7th edition and are duplicated in Latin script.",
         "For master's and doctoral students, a supervisor's recommendation is attached.",
         "The number of co-authors does not exceed five.",
         "The author was not published in the previous issue of the journal."],
  "kk": ["Мақала бұрын жарияланбаған және басқа журналда қаралмайды.",
         "Мақала файлы DOCX немесе RTF форматында, көлемі 10–15 бет, журнал талаптарына сай ресімделген.",
         "Мақаланың PDF нұсқасы қоса берілген.",
         "Атауы, аңдатпасы (200–300 сөз) және түйінді сөздері (6–8) қазақ, орыс және ағылшын тілдерінде берілген.",
         "Әдебиеттер тізімі APA 7th edition бойынша ресімделген және латын графикасында қайталанған.",
         "Магистранттар мен докторанттар үшін ғылыми жетекшінің ұсынымы қоса берілген.",
         "Қосалқы авторлар саны бестен аспайды.",
         "Автор журналдың алдыңғы нөмірінде жарияланбаған."]
 },
 "reviewGuidelines": {
   "ru": "Оцените статью по восьми критериям формы рецензии и дайте аргументированное заключение. Рецензирование двойное слепое: не указывайте в тексте данные, по которым вас можно опознать. Срок рецензирования - до 30 дней, точная дата указана в приглашении. При конфликте интересов или нехватке компетенции откажитесь от рецензирования и сообщите в редакцию.",
   "en": "Evaluate the manuscript against the eight criteria of the review form and provide a reasoned conclusion. The review is double-anonymous: do not include any information that could identify you. The review period is up to 30 days; the exact due date is given in the invitation. In case of a conflict of interest or insufficient expertise, decline the review and inform the editorial office.",
   "kk": "Мақаланы рецензия нысанының сегіз өлшемі бойынша бағалап, дәлелді қорытынды беріңіз. Рецензиялау қос соқыр: мәтінде өзіңізді танытатын мәліметтерді көрсетпеңіз. Рецензиялау мерзімі - 30 күнге дейін, нақты күні шақыруда көрсетілген. Мүдделер қақтығысы болған немесе құзыретіңіз жеткіліксіз болған жағдайда рецензиялаудан бас тартып, редакцияға хабарлаңыз."
 },
 "genres": [
  {"key":"PDFVERSION","category":1,"supplementary":False,"dependent":False,"required":False,
   "name":{"ru":"PDF-версия статьи","en":"PDF version of the article","kk":"Мақаланың PDF нұсқасы"}},
  {"key":"SUPERVISORREC","category":1,"supplementary":True,"dependent":False,"required":False,
   "name":{"ru":"Рекомендация научного руководителя","en":"Supervisor's recommendation","kk":"Ғылыми жетекшінің ұсынымы"}},
  {"key":"PLAGIARISMREPORT","category":1,"supplementary":True,"dependent":False,"required":False,
   "name":{"ru":"Отчёт о проверке на оригинальность","en":"Originality (plagiarism) report","kk":"Түпнұсқалықты тексеру есебі"}},
  {"key":"ANONYMOUSVERSION","category":1,"supplementary":False,"dependent":False,"required":False,
   "name":{"ru":"Анонимная версия статьи","en":"Anonymised version of the article","kk":"Мақаланың анонимді нұсқасы"}}
 ],
 "reviewForm": {
   "title": {"ru":"Форма рецензии «Вестник ВКУ»","en":"Review form, Bulletin of EKU","kk":"«ШҚУ Жаршысы» рецензия нысаны"},
   "description": {
     "ru":"<p>Оценка статьи по критериям, установленным порядком рецензирования журнала.</p>",
     "en":"<p>Evaluation of the manuscript against the criteria set by the journal's peer review procedure.</p>",
     "kk":"<p>Мақаланы журналдың рецензиялау тәртібінде белгіленген өлшемдер бойынша бағалау.</p>"},
   "options": {"ru":["Соответствует","Соответствует частично","Не соответствует"],
               "en":["Meets the criterion","Partially meets the criterion","Does not meet the criterion"],
               "kk":["Сәйкес келеді","Ішінара сәйкес келеді","Сәйкес келмейді"]},
   "criteria": [{"ru":r,"en":e,"kk":k} for r,e,k in zip(crit_ru,crit_en,crit_kk)],
   "comments": {
     "author":{"ru":"Замечания и рекомендации автору","en":"Comments and recommendations for the author","kk":"Авторға арналған ескертулер мен ұсынымдар"},
     "editor":{"ru":"Комментарий для редакции (автор его не видит)","en":"Comments for the editorial office (not shown to the author)","kk":"Редакцияға арналған түсініктеме (автор көрмейді)"}
   }
 }
}
p = os.path.join(root,'scripts','workflow.json')
json.dump(data, open(p,'w',encoding='utf-8'), ensure_ascii=False, indent=1)
print('записано', p, '- критериев:', len(data['reviewForm']['criteria']), ', типов файлов:', len(data['genres']))
