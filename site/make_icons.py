# -*- coding: utf-8 -*-
"""把用户选的黑白线性图标处理成 App 图标与站点 favicon。

源图是「白底 + 烘焙进去的棋盘格」的 RGB 图，需要先把棋盘格洗掉、把笔画抽成
alpha 通道，再分别合成深色底（App / 深色标签栏）和白色笔画版本。
"""
import os

import numpy as np
from PIL import Image, ImageDraw, ImageFilter

BASE = r"D:\博客搭建"
SRC = os.path.join(BASE, "site", "icon-source.webp")
OUT = os.path.join(BASE, "site", "icons")
BG = (0x14, 0x18, 0x1D)   # 深蓝黑，和站点暗色底接近
INK = (0x0E, 0x11, 0x15)


def load_glyph():
    """返回白笔画 + alpha 的 RGBA 图，已裁掉四周空白。"""
    im = Image.open(SRC).convert("RGB")
    a = np.asarray(im).astype(np.float32).mean(axis=2)

    # 棋盘格的浅色底（238/255）要彻底压掉，只保留笔画与抗锯齿边缘
    lo, hi = 70.0, 205.0
    alpha = np.clip((hi - a) / (hi - lo), 0.0, 1.0) * 255.0
    alpha[a < lo] = 255.0
    alpha[a > hi] = 0.0

    rgba = np.zeros((a.shape[0], a.shape[1], 4), dtype=np.uint8)
    rgba[..., 0:3] = 255
    rgba[..., 3] = alpha.astype(np.uint8)
    glyph = Image.fromarray(rgba, "RGBA")

    bbox = glyph.split()[3].getbbox()
    return glyph.crop(bbox)


def tint(glyph, color):
    """把白色笔画换成指定颜色。"""
    arr = np.array(glyph)
    arr[..., 0:3] = color
    return Image.fromarray(arr, "RGBA")


def rounded_bg(size, color, radius_ratio=0.22):
    img = Image.new("RGBA", (size, size), (0, 0, 0, 0))
    d = ImageDraw.Draw(img)
    r = int(size * radius_ratio)
    d.rounded_rectangle([0, 0, size - 1, size - 1], radius=r, fill=color)
    return img


def compose(size, glyph, bg_color=None, fg_color=(255, 255, 255),
            fill_ratio=0.64, radius_ratio=0.22):
    """把笔画按比例放进方块，可选圆角背景。"""
    canvas = rounded_bg(size, bg_color, radius_ratio) if bg_color else Image.new(
        "RGBA", (size, size), (0, 0, 0, 0))
    target = int(size * fill_ratio)
    gw, gh = glyph.size
    scale = min(target / gw, target / gh)
    w, h = max(1, int(gw * scale)), max(1, int(gh * scale))
    g = tint(glyph, fg_color).resize((w, h), Image.LANCZOS)
    canvas.alpha_composite(g, ((size - w) // 2, (size - h) // 2))
    return canvas


def main():
    os.makedirs(OUT, exist_ok=True)
    glyph = load_glyph()
    print("glyph bbox size", glyph.size)

    # --- App 自适应图标前景（108dp 画布，内容约 62%）---
    for dpi, px in (("mdpi", 108), ("hdpi", 162), ("xhdpi", 216),
                    ("xxhdpi", 324), ("xxxhdpi", 432)):
        folder = os.path.join(OUT, "mipmap-%s" % dpi)
        os.makedirs(folder, exist_ok=True)
        fg = compose(px, glyph, bg_color=None, fill_ratio=0.62, radius_ratio=0)
        fg.save(os.path.join(folder, "ic_launcher_foreground.png"))

        # 兼容 Android 8 以下的方形图标
        legacy = compose(px, glyph, bg_color=BG, fill_ratio=0.60, radius_ratio=0.22)
        legacy.save(os.path.join(folder, "ic_launcher.png"))
        round_icon = compose(px, glyph, bg_color=BG, fill_ratio=0.60, radius_ratio=0.5)
        round_icon.save(os.path.join(folder, "ic_launcher_round.png"))

    # --- favicon：深底白笔画，小尺寸单独加大笔画占比 ---
    fav = {}
    # 小尺寸笔画会细到看不清，先把笔画加粗一点再缩
    def thicken(g, px):
        a = g.split()[3].filter(ImageFilter.MaxFilter(px * 2 + 1))
        out = g.copy()
        out.putalpha(a)
        return out

    for size, ratio, bold in ((16, 0.86, 2), (32, 0.80, 1), (48, 0.72, 1),
                              (180, 0.64, 0), (512, 0.62, 0)):
        g = thicken(glyph, bold) if bold else glyph
        img = compose(size, g, bg_color=BG, fill_ratio=ratio, radius_ratio=0.22)
        path = os.path.join(OUT, "favicon-%d.png" % size)
        img.save(path)
        fav[size] = img

    # 多尺寸 ico
    fav[16].save(os.path.join(OUT, "favicon.ico"),
                 sizes=[(16, 16), (32, 32), (48, 48)])

    # 预览图：把各尺寸并排放大展示，方便目检
    sheet = Image.new("RGBA", (1000, 240), (245, 245, 245, 255))
    x = 10
    for size in (16, 32, 48, 180):
        img = fav[size]
        sheet.alpha_composite(img, (x, 10))
        x += size + 12
        big = img.resize((size * 2, size * 2), Image.NEAREST)
        sheet.alpha_composite(big, (x, 10))
        x += size * 2 + 16
    sheet.save(os.path.join(OUT, "preview-sheet.png"))
    print("saved icons to", OUT)


if __name__ == "__main__":
    main()
