# -*- coding: utf-8 -*-
"""Draw the recommended-architecture figure for the Stage-1 report.

Renders a clean PNG instead of ASCII art: CJK glyphs in a monospace block
break column alignment in Word, and the diagram is the core visual of §10.
"""
import os

from PIL import Image, ImageDraw, ImageFont

OUT = r"D:\博客搭建\analysis\render\architecture.png"

FONT_CN = r"C:\Windows\Fonts\msyh.ttc"
FONT_CN_BOLD = r"C:\Windows\Fonts\msyhbd.ttc"

INK = (26, 26, 26)
ACCENT = (31, 58, 95)
MUTED = (90, 90, 90)
BOX_FILL = (242, 246, 251)
INNER_FILL = (255, 255, 255)
BORDER = (31, 58, 95)
SOFT = (208, 214, 222)


def font(size, bold=False):
    return ImageFont.truetype(FONT_CN_BOLD if bold else FONT_CN, size)


def rounded(draw, box, radius=18, fill=BOX_FILL, outline=BORDER, width=3):
    draw.rounded_rectangle(box, radius=radius, fill=fill, outline=outline, width=width)


def center_text(draw, cx, y, text, f, fill=INK):
    w = draw.textlength(text, font=f)
    draw.text((cx - w / 2, y), text, font=f, fill=fill)


def main():
    W, H = 1800, 1050
    img = Image.new("RGB", (W, H), "white")
    d = ImageDraw.Draw(img)

    f_title = font(34, True)
    f_sub = font(28, True)
    f_body = font(26)
    f_small = font(23)
    cx = W // 2

    # ---- Android app band ----
    app_top = 40
    app_h = 520
    rounded(d, (60, app_top, W - 60, app_top + app_h), fill=BOX_FILL)
    center_text(d, cx, app_top + 24, "Android 客户端（薄壳）", f_title, ACCENT)

    # Compose outer layer
    y = app_top + 96
    d.text((110, y), "Compose 外层（少量原生代码）", font=f_body, fill=INK)
    d.text((110, y + 40),
           "Splash · 启动自检 · 错误页 · 下拉刷新 · 底部安全区",
           font=f_small, fill=MUTED)

    # WebView inner box
    inner_top = y + 96
    inner_h = 168
    rounded(d, (110, inner_top, W - 110, inner_top + inner_h),
            radius=14, fill=INNER_FILL, outline=SOFT, width=3)
    center_text(d, cx, inner_top + 26, "WebView：现有 Sakurairo 站点", f_sub, INK)
    center_text(d, cx, inner_top + 74,
                "首页 / 文章 / 归档 / 搜索 / 登录 / 后台", f_small, MUTED)
    center_text(d, cx, inner_top + 114,
                "+ mu-plugin 注入的移动适配层（CSS / JS）", f_small, MUTED)

    # Native capabilities
    y2 = inner_top + inner_h + 34
    d.text((110, y2), "原生能力（仅在 WebView 无法完成时调用）", font=f_body, fill=INK)
    d.text((110, y2 + 42),
           "相册选择 · 上传进度 · 文件下载 · 系统分享 · 剪贴板 · 返回键 · Cookie 持久化",
           font=f_small, fill=MUTED)

    # ---- arrow ----
    ax = cx
    top = app_top + app_h + 18
    bottom = top + 96
    d.line([(ax, top), (ax, bottom - 16)], fill=BORDER, width=4)
    d.polygon([(ax - 14, bottom - 18), (ax + 14, bottom - 18), (ax, bottom + 4)], fill=BORDER)
    label = "HTTPS（备案完成后启用；当前为 IP + HTTP）"
    tw = d.textlength(label, font=f_small)
    d.rectangle((ax + 26, top + 22, ax + 26 + tw + 24, top + 22 + 44), fill="white")
    d.text((ax + 38, top + 28), label, font=f_small, fill=MUTED)

    # ---- WordPress band ----
    wp_top = bottom + 40
    wp_h = 300
    rounded(d, (60, wp_top, W - 60, wp_top + wp_h), fill=BOX_FILL)
    center_text(d, cx, wp_top + 24, "WordPress（现有，不重建）", f_title, ACCENT)

    chain = "nginx 1.26  →  PHP 8.0  →  WordPress 7.1.5  →  MariaDB 10.5"
    center_text(d, cx, wp_top + 96, chain, f_sub, INK)

    rounded(d, (110, wp_top + 150, W - 110, wp_top + 258),
            radius=14, fill=INNER_FILL, outline=SOFT, width=3)
    center_text(d, cx, wp_top + 168, "REST API  /wp-json/", f_sub, INK)
    center_text(d, cx, wp_top + 212,
                "供原生侧按需调用（上传 / 草稿 / 统计）；页面渲染不走这里",
                f_small, MUTED)

    img.save(OUT, "PNG")
    print("saved", OUT, os.path.getsize(OUT))


if __name__ == "__main__":
    main()
