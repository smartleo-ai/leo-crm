"""Makes Leo CRM's icons and email logo from Leo's own mark (leo-company/brand/logo.png), at the sizes
Relaticle's image ships its own in. Run from this folder when the mark changes:

    python make.py C:/Users/micha/Documents/GitHub/leo-company/brand/logo.png
"""

import pathlib
import sys

from PIL import Image, ImageDraw, ImageFont

HERE = pathlib.Path(__file__).resolve().parent
OUT = HERE / "public"
FONT = HERE.parent.parent.parent / "leohouse" / "fonts" / "DejaVuSans-Bold.ttf"
BLUE = (36, 71, 201, 255)

mark = Image.open(sys.argv[1]).convert("RGBA")
box = mark.getbbox()
mark = mark.crop(box) if box else mark


def square(size: int, pad: float, background=None) -> Image.Image:
    canvas = Image.new("RGBA", (size, size), background or (0, 0, 0, 0))
    inner = int(size * (1 - 2 * pad))
    m = mark.copy()
    m.thumbnail((inner, inner), Image.LANCZOS)
    canvas.alpha_composite(m, ((size - m.width) // 2, (size - m.height) // 2))
    return canvas


def lockup(width: int, height: int, colour) -> Image.Image:
    canvas = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    m = mark.copy()
    m.thumbnail((int(height * 0.8), int(height * 0.8)), Image.LANCZOS)
    canvas.alpha_composite(m, (int(height * 0.1), (height - m.height) // 2))
    font = ImageFont.truetype(str(FONT), int(height * 0.42))
    draw = ImageDraw.Draw(canvas)
    x = int(height * 0.1) + m.width + int(height * 0.2)
    top, bottom = draw.textbbox((0, 0), "Leo CRM", font=font)[1::2]
    draw.text((x, (height - (bottom - top)) // 2 - top), "Leo CRM", font=font, fill=colour)
    return canvas


white = (255, 255, 255, 255)
(OUT / "brand").mkdir(parents=True, exist_ok=True)
square(180, 0.08, white).convert("RGB").save(OUT / "apple-touch-icon.png")
square(96, 0.04).save(OUT / "favicon-96x96.png")
square(192, 0.06).save(OUT / "web-app-manifest-192x192.png")
square(512, 0.06).save(OUT / "web-app-manifest-512x512.png")
square(192, 0.2, white).save(OUT / "web-app-manifest-maskable-192x192.png")
square(512, 0.2, white).save(OUT / "web-app-manifest-maskable-512x512.png")
square(256, 0.04).save(OUT / "favicon.ico", sizes=[(16, 16), (32, 32), (48, 48), (64, 64)])
lockup(720, 192, (17, 24, 39, 255)).save(OUT / "brand" / "email-logo.png")
lockup(720, 192, white).save(OUT / "brand" / "email-logo-dark.png")
lockup(960, 256, white).save(OUT / "brand" / "logo-white.png")
print("made", sorted(p.name for p in OUT.rglob("*.png")) + ["favicon.ico"])
