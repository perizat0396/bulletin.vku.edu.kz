"""Эталонная статья, проходящая все проверки кодом; тесты ломают в ней одно место."""

TITLE = ("ИСКУССТВЕННЫЙ ИНТЕЛЛЕКТ В ОБРАЗОВАНИИ", {"bold": True, "center": True})

REFS_MAIN = [
    f"{i}. Author{i} A. ({2015 + i % 8}). Study number {i} on machine learning in schools. Journal of Education, {i}(1), 1-10. https://doi.org/10.1000/ref{i}"
    for i in range(1, 11)
]
REFS_ENGLISH = [
    f"{i}. Author{i} A. ({2015 + i % 8}). Study number {i} on machine learning in schools. Journal of Education, {i}(1), 1-10."
    for i in range(1, 11)
]


def words(n: int) -> str:
    return " ".join(["слово"] * n)


def kw(n: int) -> str:
    return ", ".join(f"термин{i}" for i in range(n))


HEADINGS = {
    "ru": ("Введение", "Список литературы"),
    "kk": ("Кіріспе", "Әдебиеттер тізімі"),
    "en": ("Introduction", "References"),
}
TITLES = {
    "ru": TITLE,
    "kk": ("ЖАСАНДЫ ИНТЕЛЛЕКТ БІЛІМ БЕРУДЕ", {"bold": True, "center": True}),
    "en": ("ARTIFICIAL INTELLIGENCE IN EDUCATION", {"bold": True, "center": True}),
}


def good_article(refs=True, english=True, authors="И.И. Иванов¹*, А.Б. Петрова²", lang="ru") -> list:
    intro, refs_heading = HEADINGS[lang]
    # Английская статья: единственный список References служит и оригиналом, и латиницей.
    own_english_block = english and lang != "en"
    items = [
        "УДК 004.8",
        "МРНТИ 28.23.25",
        TITLES[lang],
        authors,
        "¹Восточно-Казахстанский университет, Усть-Каменогорск, Казахстан",
        "Аңдатпа", words(220), "Түйін сөздер: " + kw(6),
        "Аннотация", words(220), "Ключевые слова: " + kw(6),
        "Abstract", words(220), "Keywords: " + kw(6),
        intro,
        "Как показано в [1], [2, 3] и [4–10], тема актуальна.",
    ]
    if refs:
        items += [refs_heading] + REFS_MAIN
    if own_english_block:
        items += ["References"] + REFS_ENGLISH
    items += ["Сведения об авторах", "Иванов Иван Иванович, профессор"]
    return items


GOOD_KWARGS = {"pages_hint": 12, "images": 6}
