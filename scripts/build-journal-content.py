"""Build per-journal OJS settings from the shared requirements and journal
manifest.
"""

import html
import json
import re
from pathlib import Path


ROOT = Path(__file__).resolve().parent
MANIFEST = json.loads((ROOT / "journals.json").read_text(encoding="utf-8"))
JOURNALS = MANIFEST["journals"]
WORKFLOW = json.loads((ROOT / "workflow.json").read_text(encoding="utf-8"))
PAGES = json.loads((ROOT / "pages.json").read_text(encoding="utf-8"))
INFORMATION = json.loads((ROOT / "information.json").read_text(encoding="utf-8"))
POLICIES = json.loads((ROOT / "policies.json").read_text(encoding="utf-8"))
OUTPUT = ROOT / "generated"
LOCALES = ("ru", "kk", "en")

SCOPE_HEADING = {
    "ru": "Тематика и разделы",
    "kk": "Бағыттары мен бөлімдері",
    "en": "Scope and sections",
}

# Разделы «Правил для авторов», которых нет отдельным заголовком в ТЗ: в ТЗ
# название, авторы, аффилиация, аннотация и ключевые слова идут каждый своим
# заголовком подряд.
RULES_HEADINGS = {
    "ru": ("Название, авторы и аффилиация", "Аннотация и ключевые слова"),
    "kk": ("Атауы, авторлар және аффилиация", "Аннотация және түйінді сөздер"),
    "en": ("Title, authors and affiliation", "Abstract and keywords"),
}

DESCRIPTION = {
    "ru": "Публикует научные статьи по направлениям, перечисленным в разделах журнала.",
    "kk": "Журнал бөлімдерінде көрсетілген бағыттар бойынша ғылыми мақалаларды жариялайды.",
    "en": "Publishes research articles in the fields listed in the journal sections.",
}

# The first five headings in the source guidelines describe the old single-journal
# structure. The sixth starts the common manuscript requirements from the TЗ.
REQUIREMENT_HEADING = {
    "ru": "Требования к оформлению научной статьи",
    "kk": "Ғылыми мақаланы рәсімдеуге қойылатын талаптар",
    "en": "Requirements for the Preparation of a Research Article",
}


def author_rules(requirements, scope, locale):
    """Правила для авторов из ТЗ - 13 разделами, как у Вестника ВКТУ.

    В ТЗ 42 заголовка одного уровня подряд, в том числе строки параметров
    («Шрифт: Times New Roman», «верхнее - 2 см») и пример формулы. Текст не
    меняется: заголовки ТЗ становятся разделами (h2, их нумеруют стили) и
    подразделами (h3), строки параметров - списком, пример формулы -
    абзацем. Порядок заголовков одинаков на трёх языках, поэтому разбор по
    номерам.
    """
    parts = re.split(r"<h3>(.*?)</h3>", requirements)
    heads, bodies = parts[1::2], parts[2::2]
    if parts[0] or len(heads) != 42:
        raise ValueError(f"Unexpected author requirements structure in {locale}")
    authors_heading, abstract_heading = RULES_HEADINGS[locale]

    def h2(text):
        return f"<h2>{text}</h2>"

    def sub(i):
        return f"<h3>{heads[i]}</h3>{bodies[i]}"

    margins_label = re.sub(r"<[^>]+>", "", bodies[10]).strip()
    margins = ", ".join(h[0].lower() + h[1:] for h in heads[11:15])
    formatting = (
        f"<h3>{heads[8]}</h3><ul>"
        f"<li>{heads[9]}</li><li>{heads[10]}</li>"
        f"<li>{margins_label} {margins}</li>"
        f"<li>{heads[15]}</li><li>{heads[16]}</li></ul>{bodies[16]}"
    )
    imrad = "".join(f"<p><strong>{heads[i]}</strong></p>{bodies[i]}" for i in range(18, 22))
    for i in (8, 9, 11, 12, 13, 14, 15, 24, 28, 30):
        if bodies[i]:
            raise ValueError(f"Unexpected text after heading {i} in {locale}")
    return "".join([
        h2(SCOPE_HEADING[locale]), scope,
        h2(heads[0]), bodies[0], sub(35),
        h2(heads[1]), bodies[1], sub(36), sub(17), imrad,
        h2(authors_heading), sub(2), f"<h3>{heads[3]}</h3>{bodies[3]}{bodies[34]}", sub(4), sub(38),
        h2(abstract_heading), sub(5), sub(6),
        h2(heads[7]), bodies[7], formatting,
        h2(heads[22]), bodies[22],
        h2(heads[23]), bodies[23],
        h2(heads[24]), sub(25), sub(26), sub(27),
        h2(heads[28]), sub(29), f"<p>{heads[30]}</p>", sub(31), sub(32), sub(33),
        h2(heads[37]), bodies[37],
        h2(heads[40]), bodies[40],
        h2(heads[41]), bodies[41], sub(39),
    ])


# Разделы «Порядка рецензирования», которых нет заголовком в ТЗ: там после
# двух заголовков идут абзацы подряд.
REVIEW_HEADINGS = {
    "ru": ("Первичная проверка", "Заключение рецензента", "Доработка и решение",
           "Как стать рецензентом", "Работа рецензента на портале", "Хранение рецензий"),
    "kk": ("Бастапқы тексеру", "Рецензенттің қорытындысы", "Пысықтау және шешім",
           "Рецензент болу", "Рецензенттің порталдағы жұмысы", "Рецензияларды сақтау"),
    "en": ("Initial screening", "Reviewer's report", "Revision and decision",
           "Becoming a reviewer", "Reviewing on the portal", "Storage of reviews"),
}


def peer_review(content, steps, become, locale):
    """«Порядок рецензирования» из ТЗ - семью разделами, вместе с шагами
    рецензента (бывшая «Инструкция для рецензента»), как «Инструкции для
    рецензентов» у Вестника ВКТУ - одной страницей.

    Текст ТЗ не меняется: 19 блоков (абзацы, списки, два заголовка)
    раскладываются по разделам по номерам, порядок одинаков на трёх языках.
    Принципы - списком «Принцип - пояснение».
    """
    blocks = re.findall(r"<(p|ul|h3)>(.*?)</\1>", content, re.S)
    if len(blocks) != 19 or [b[0] for b in blocks].count("h3") != 2 or "".join(
        f"<{t}>{v}</{t}>" for t, v in blocks
    ) != content:
        raise ValueError(f"Unexpected peer review structure in {locale}")
    html_of = [f"<{t}>{v}</{t}>" for t, v in blocks]
    principles = []
    for t, v in blocks[5:10]:
        term, sep, rest = v.partition(" - ")
        if t != "p" or not sep:
            raise ValueError(f"Unexpected principle in {locale}: {v[:40]}")
        principles.append(f"<li><strong>{term}</strong> - {rest}</li>")
    first, report, decision, join, portal, storage = REVIEW_HEADINGS[locale]

    def h2(text):
        return f"<h2>{text}</h2>"

    return "".join([
        html_of[0],
        h2(first), html_of[1], html_of[2],
        h2(blocks[3][1]), html_of[4], "<ul>" + "".join(principles) + "</ul>",
        h2(blocks[10][1]), html_of[11], html_of[12],
        h2(report), html_of[13], html_of[14],
        h2(decision), html_of[15], html_of[16],
        # Якорь для ссылок «Стать рецензентом» (подвал, главная серии).
        f'<h2 id="becomeReviewer">{join}</h2>', become,
        h2(portal), steps,
        h2(storage), html_of[17], html_of[18],
    ])


def paragraph(value):
    return f"<p>{html.escape(value)}</p>"


def journal_scope(journal, locale):
    return "<ul>" + "".join(
        f"<li>{html.escape(section['title'][locale])}</li>"
        for section in journal["sections"]
    ) + "</ul>"


def policy_values(journal, locale):
    journal_url = f"/{journal['path']}/{locale}"
    return {
        "journal_name": html.escape(journal["name"][locale]),
        "publisher": html.escape(
            MANIFEST["common"].get("publisherNames", {}).get(locale)
            or MANIFEST["common"]["publisherInstitution"]
        ),
        "doi_prefix": html.escape(MANIFEST["doi"]["prefix"]),
        "sections": journal_scope(journal, locale),
        "submissions_url": f"{journal_url}/about/submissions",
        "contact_url": f"{journal_url}/about/contact",
        "review_url": f"{journal_url}/peer-review",
        "ethics_url": f"{journal_url}/publication-ethics",
        "guidelines_url": f"{journal_url}/about/submissions#authorGuidelines",
        "checklist_url": f"{journal_url}/about/submissions#submissionChecklist",
        "register_url": f"{journal_url}/user/register",
        "apply_url": f"{journal_url}/reviewerapply",
        "home_url": journal_url,
    }


# Страницы одной вкладки меню читаются вместе, поэтому внизу каждой - ссылки на
# остальные страницы той же вкладки: «О журнале», «Редакция», «Авторам» и
# «Рецензентам» - по одной странице, без вкладок («Авторам» - страница темы
# about/submissions, «Рецензентам» - «Порядок рецензирования»).
RELATED_GROUPS = [
    ["publication-details", "open-access"],
    ["editorial-policy", "publication-ethics"],
]
POLICY_ORDER = [path for group in RELATED_GROUPS for path in group]

RELATED_HEADING = {
    "ru": "Другие страницы раздела",
    "kk": "Бөлімнің басқа беттері",
    "en": "Other pages in this section",
}


def policy_titles():
    """Заголовки страниц политик из обоих источников: ТЗ и policies.json."""
    titles = {}
    for source in (PAGES["staticPages"], POLICIES["staticPages"]):
        for page in source:
            if page["path"] in POLICY_ORDER:
                titles[page["path"]] = page["title"]
    missing = [path for path in POLICY_ORDER if path not in titles]
    if missing:
        raise ValueError(f"No title for policy pages: {missing}")
    return titles


def related_block(journal, current_path, locale, titles):
    group = next(group for group in RELATED_GROUPS if current_path in group)
    items = []
    for path in group:
        if path == current_path:
            continue
        url = f"/{journal['path']}/{locale}/{path}"
        items.append(f'<li><a href="{url}">{html.escape(titles[path][locale])}</a></li>')
    heading = RELATED_HEADING[locale]
    return (
        f'<nav class="vestnik_related" aria-label="{html.escape(heading)}">'
        f"<h2>{html.escape(heading)}</h2><ul>{''.join(items)}</ul></nav>"
    )


def make_pages(journal):
    row = {"journalPath": journal["path"], "context": {}, "staticPages": []}
    row["context"]["contactEmail"] = journal["contactEmail"]
    row["context"]["contactName"] = "Редакция журнала"
    # Поддержка портала: пока отдельной службы нет, вопросы по работе сайта
    # идут в ту же редакцию. Заменить, когда заказчик назовёт ответственного.
    row["context"]["supportName"] = "Редакция журнала (вопросы по работе портала)"
    row["context"]["supportEmail"] = journal["contactEmail"]
    # Почтовый адрес в OJS не переводится: поле одно на все языки.
    row["context"]["mailingAddress"] = PAGES["context"]["mailingAddress"]["ru"]
    for locale in LOCALES:
        name = journal["name"][locale]
        scope_heading = SCOPE_HEADING[locale]
        description = paragraph(name) + paragraph(DESCRIPTION[locale])
        # The page template supplies the journal name and verified identifiers.
        # Keep the editable OJS field focused on the journal's actual scope.
        about = f"<h2>{scope_heading}</h2>{journal_scope(journal, locale)}"
        source_guidelines = PAGES["context"]["authorGuidelines"][locale]
        marker = f"<h3>{REQUIREMENT_HEADING[locale]}</h3>"
        if source_guidelines.count(marker) != 1:
            raise ValueError(f"Cannot find author requirements for {locale}")
        requirements = source_guidelines[source_guidelines.index(marker):]
        if re.search(r"<h3>.*(?:Вестник|Bulletin).*?</h3>", requirements):
            raise ValueError(f"Old journal heading remains in {locale} requirements")
        row["context"].setdefault("description", {})[locale] = description
        row["context"].setdefault("about", {})[locale] = about
        row["context"].setdefault("authorGuidelines", {})[locale] = author_rules(
            requirements, journal_scope(journal, locale), locale
        )
        row["context"].setdefault("pageFooter", {})[locale] = PAGES["context"]["pageFooter"][locale]

        # OJS already renders these three fields at /information/{audience}.
        # Keep links domain-independent and scoped to the current journal/locale.
        journal_url = f"/{journal['path']}/{locale}"
        urls = {
            "home_url": journal_url,
            "about_url": f"{journal_url}/about",
            "submissions_url": f"{journal_url}/about/submissions",
            "current_url": f"{journal_url}/issue/current",
            "archive_url": f"{journal_url}/issue/archive",
            "search_url": f"{journal_url}/search",
            "contact_url": f"{journal_url}/about/contact",
            "announcements_url": f"{journal_url}/announcement",
            "oa_url": f"{journal_url}/open-access",
            "details_url": f"{journal_url}/publication-details",
            "oai_url": f"{journal_url}/oai",
            "rss_url": f"{journal_url}/gateway/plugin/WebFeedGatewayPlugin/rss2",
            "atom_url": f"{journal_url}/gateway/plugin/WebFeedGatewayPlugin/atom",
            "all_search_url": f"/index/{locale}/search",
        }
        # Строка ISSN в «Данных для каталога» - только у серий, где он есть.
        issn_label = {"ru": "ISSN (печатная версия)", "kk": "ISSN (баспа нұсқасы)", "en": "ISSN (print)"}[locale]
        issn_item = (
            f"<li><strong>{issn_label}:</strong> {html.escape(journal['printIssn'])}</li>"
            if journal.get("printIssn") else ""
        )
        for audience, setting in (
            ("readers", "readerInformation"),
            ("librarians", "librarianInformation"),
        ):
            row["context"].setdefault(setting, {})[locale] = INFORMATION[audience][locale].format(
                **{**policy_values(journal, locale), **urls}, issn_item=issn_item,
            )
        # «Информация для авторов» в OJS - порядок подачи: его показывает
        # страница «Авторам» (about/submissions) разделом «Как подать статью».
        row["context"].setdefault("authorInformation", {})[locale] = (
            POLICIES["authorSteps"][locale].format(**policy_values(journal, locale))
        )
        row["context"].setdefault("privacyStatement", {})[locale] = (
            POLICIES["privacyStatement"][locale].format(**policy_values(journal, locale))
        )

    for source_page in PAGES["staticPages"]:
        if source_page["path"] == "registration-data":
            # The source gives an umbrella registration year and issue schedule;
            # neither has been confirmed separately for the five journals.
            continue
        page = {"path": source_page["path"], "title": source_page["title"], "content": {}}
        for locale in LOCALES:
            content = source_page["content"][locale]
            replacements = {
                "ru": ['научный журнал «Вестник ВКУ имени С. Аманжолова»', 'Научный журнал «Вестник ВКУ имени С. Аманжолова»'],
                "kk": ['«С. Аманжолов атындағы ШҚУ хабаршысы»', '«С. Аманжолов атындағы ШҚУ Хабаршысы»'],
                "en": ['the scientific journal Bulletin of S. Amanzholov EKU', 'The scientific journal Bulletin of S. Amanzholov EKU'],
            }
            for old in replacements[locale]:
                content = content.replace(old, html.escape(journal["name"][locale]))
            if source_page["path"] == "peer-review":
                content = peer_review(
                    content, POLICIES["reviewerSteps"][locale],
                    POLICIES["becomeReviewer"][locale].format(**policy_values(journal, locale)), locale,
                )
            # Static Pages renders the page title as h1 in our template override.
            # The source documents use h3 for their first nested sections.
            content = content.replace("<h3>", "<h2>").replace("</h3>", "</h2>")
            page["content"][locale] = content
        row["staticPages"].append(page)

    for source_page in POLICIES["staticPages"]:
        if any(page["path"] == source_page["path"] for page in row["staticPages"]):
            raise ValueError(f"Duplicate policy path: {source_page['path']}")
        row["staticPages"].append({
            "path": source_page["path"],
            "title": source_page["title"],
            "content": {
                locale: source_page["content"][locale].format(**policy_values(journal, locale))
                for locale in LOCALES
            },
        })

    titles = policy_titles()
    for page in row["staticPages"]:
        if page["path"] not in POLICY_ORDER:
            continue
        for locale in LOCALES:
            page["content"][locale] += related_block(journal, page["path"], locale, titles)
    return row


def make_workflow(journal):
    row = json.loads(json.dumps(WORKFLOW, ensure_ascii=False))
    row["journalPath"] = journal["path"]
    row["settings"]["privacyStatement"] = {
        locale: POLICIES["privacyStatement"][locale].format(**policy_values(journal, locale))
        for locale in LOCALES
    }
    return row


def main():
    if len(JOURNALS) != 5 or {j["path"] for j in JOURNALS} != {"tfm", "nat", "pp", "sh", "el"}:
        raise ValueError("Expected the five approved journals")
    OUTPUT.mkdir(exist_ok=True)
    for journal in JOURNALS:
        if len(journal["sections"]) != 6:
            raise ValueError(f"Expected six sections for {journal['path']}")
        for kind, data in (("pages", make_pages(journal)), ("workflow", make_workflow(journal))):
            (OUTPUT / f"{journal['path']}-{kind}.json").write_text(
                json.dumps(data, ensure_ascii=False, indent=2) + "\n", encoding="utf-8"
            )
    print("Generated content for five journals in", OUTPUT)


if __name__ == "__main__":
    main()
