"""Заглушки картинок по сферам серий: ojs/themes/vestnik/assets/series/<путь>/{hero,c1..c4}.svg.

Каждую можно заменить своим файлом с тем же именем и расширением .jpg: тема берёт
.jpg, если он лежит рядом, иначе заглушку .svg.
"""
import pathlib

OUT = pathlib.Path(__file__).resolve().parent.parent / "ojs/themes/vestnik/assets/series"

# path -> (цвет 1, цвет 2, мотив)
SERIES = {
    "tfm": ("#17206a", "#3b63f2", "hex"),
    "nat": ("#0f3d63", "#2fa3c7", "orbit"),
    "pp": ("#2a2a7a", "#7a6af0", "book"),
    "sh": ("#4a1f6b", "#d06ad0", "arcs"),
    "el": ("#0d3b55", "#3bbf9a", "bars"),
}


def motif(kind, w, h, seed):
    cx, cy = w * (0.5 + 0.12 * ((seed % 3) - 1)), h * 0.5
    r = min(w, h) * 0.28
    g = f'fill="none" stroke="#fff" stroke-opacity=".75" stroke-width="{max(2, min(w, h) // 90)}" stroke-linecap="round" stroke-linejoin="round"'
    if kind == "hex":
        pts = " ".join(f"{cx + r * __import__('math').cos(i * 1.0472):.0f},{cy + r * __import__('math').sin(i * 1.0472):.0f}" for i in range(6))
        return f'<polygon points="{pts}" {g}/><circle cx="{cx:.0f}" cy="{cy:.0f}" r="{r * .35:.0f}" {g}/>'
    if kind == "orbit":
        return (f'<ellipse cx="{cx:.0f}" cy="{cy:.0f}" rx="{r:.0f}" ry="{r * .38:.0f}" {g}/>'
                f'<ellipse cx="{cx:.0f}" cy="{cy:.0f}" rx="{r:.0f}" ry="{r * .38:.0f}" transform="rotate(60 {cx:.0f} {cy:.0f})" {g}/>'
                f'<ellipse cx="{cx:.0f}" cy="{cy:.0f}" rx="{r:.0f}" ry="{r * .38:.0f}" transform="rotate(120 {cx:.0f} {cy:.0f})" {g}/>'
                f'<circle cx="{cx:.0f}" cy="{cy:.0f}" r="{r * .12:.0f}" fill="#fff"/>')
    if kind == "book":
        return (f'<path d="M{cx - r:.0f} {cy - r * .6:.0f} Q{cx - r * .5:.0f} {cy - r * .8:.0f} {cx:.0f} {cy - r * .5:.0f} Q{cx + r * .5:.0f} {cy - r * .8:.0f} {cx + r:.0f} {cy - r * .6:.0f} V{cy + r * .6:.0f} Q{cx + r * .5:.0f} {cy + r * .3:.0f} {cx:.0f} {cy + r * .6:.0f} Q{cx - r * .5:.0f} {cy + r * .3:.0f} {cx - r:.0f} {cy + r * .6:.0f} Z" {g}/>'
                f'<line x1="{cx:.0f}" y1="{cy - r * .5:.0f}" x2="{cx:.0f}" y2="{cy + r * .6:.0f}" {g}/>')
    if kind == "arcs":
        return "".join(f'<circle cx="{cx + (i - 1) * r * .7:.0f}" cy="{cy:.0f}" r="{r * .6:.0f}" {g}/>' for i in range(3))
    return "".join(
        f'<rect x="{cx - r + i * r * .55:.0f}" y="{cy + r * .6 - r * hh:.0f}" width="{r * .38:.0f}" height="{r * hh:.0f}" rx="6" {g}/>'
        for i, hh in enumerate((.5, .9, .7, 1.3)))


def svg(c1, c2, kind, w, h, seed):
    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w} {h}" preserveAspectRatio="xMidYMid slice">'
        f'<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="{c1}"/><stop offset="1" stop-color="{c2}"/></linearGradient></defs>'
        f'<rect width="{w}" height="{h}" fill="url(#g)"/>'
        f'<circle cx="{w * (.15 + .2 * (seed % 4)):.0f}" cy="{h * .2:.0f}" r="{min(w, h) * .35:.0f}" fill="#fff" fill-opacity=".07"/>'
        f'<circle cx="{w * .85:.0f}" cy="{h * .85:.0f}" r="{min(w, h) * .45:.0f}" fill="#fff" fill-opacity=".06"/>'
        f'{motif(kind, w, h, seed)}</svg>'
    )


for path, (c1, c2, kind) in SERIES.items():
    d = OUT / path
    d.mkdir(parents=True, exist_ok=True)
    (d / "hero.svg").write_text(svg(c1, c2, kind, 1600, 700, 0), encoding="utf-8")
    for i, (w, h) in enumerate(((520, 520), (360, 560), (360, 360), (520, 420)), start=1):
        (d / f"c{i}.svg").write_text(svg(c1, c2, kind, w, h, i), encoding="utf-8")
print("ok", OUT)
