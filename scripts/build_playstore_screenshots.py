import os
from PIL import Image, ImageDraw, ImageFont, ImageFilter

def make_screenshot_showcase(
    source_img_path,
    pill_text,
    title_text,
    subtitle_text,
    output_path,
    width=1080,
    height=2400
):
    # 1. Canvas Base: Premium Dark Emerald Slate Gradient
    canvas = Image.new("RGBA", (width, height), (10, 18, 16, 255))
    draw = ImageDraw.Draw(canvas)
    
    # Smooth gradient
    for y in range(height):
        ratio = y / height
        # Gradient from #091311 to #10241E
        r = int(9 * (1 - ratio) + 16 * ratio)
        g = int(20 * (1 - ratio) + 36 * ratio)
        b = int(17 * (1 - ratio) + 30 * ratio)
        draw.line([(0, y), (width, y)], fill=(r, g, b, 255))
        
    # Ambient top & center soft glow
    glow = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    glow_draw = ImageDraw.Draw(glow)
    glow_draw.ellipse([width//2 - 400, 300, width//2 + 400, 1100], fill=(37, 211, 102, 30))
    glow_draw.ellipse([width//2 - 250, 450, width//2 + 250, 950], fill=(16, 185, 129, 35))
    glow = glow.filter(ImageFilter.GaussianBlur(60))
    canvas = Image.alpha_composite(canvas, glow)
    
    # 2. Top Header Typography Area
    text_canvas = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    tdraw = ImageDraw.Draw(text_canvas)
    
    font_bold = "C:/Windows/Fonts/segoeuib.ttf"
    font_reg = "C:/Windows/Fonts/segoeui.ttf"
    
    f_pill = ImageFont.truetype(font_bold, 28)
    f_title = ImageFont.truetype(font_bold, 58)
    f_sub = ImageFont.truetype(font_reg, 32)
    
    # Pill Tag
    pill_y = 110
    pill_bbox = tdraw.textbbox((0, 0), pill_text, font=f_pill)
    pill_tw = pill_bbox[2] - pill_bbox[0]
    pill_w = pill_tw + 44
    pill_h = 52
    pill_x = (width - pill_w) // 2
    
    tdraw.rounded_rectangle([pill_x, pill_y, pill_x + pill_w, pill_y + pill_h], radius=26,
                           fill=(37, 211, 102, 45), outline=(52, 211, 153, 190), width=2)
    tdraw.text((pill_x + 22, pill_y + 10), pill_text, fill=(52, 211, 153, 255), font=f_pill)
    
    # Headline (Title) - centered, wrap if needed
    title_y = 195
    # Measure title
    t_bbox = tdraw.textbbox((0, 0), title_text, font=f_title)
    t_tw = t_bbox[2] - t_bbox[0]
    tdraw.text(((width - t_tw) // 2, title_y), title_text, fill=(255, 255, 255, 255), font=f_title)
    
    # Subtitle - centered
    sub_y = 280
    s_bbox = tdraw.textbbox((0, 0), subtitle_text, font=f_sub)
    s_tw = s_bbox[2] - s_bbox[0]
    tdraw.text(((width - s_tw) // 2, sub_y), subtitle_text, fill=(167, 243, 208, 240), font=f_sub)
    
    canvas = Image.alpha_composite(canvas, text_canvas)
    
    # 3. Smartphone Mockup Frame
    # Dimensions of phone on canvas:
    phone_w = 880
    phone_h = 1880
    phone_x = (width - phone_w) // 2
    phone_y = 390
    corner_radius = 64
    bezel = 20
    
    # Multi-layer drop shadow behind phone
    shadow = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    sdraw = ImageDraw.Draw(shadow)
    sdraw.rounded_rectangle(
        [phone_x - 10, phone_y + 25, phone_x + phone_w + 10, phone_y + phone_h + 30],
        radius=corner_radius + 4,
        fill=(0, 0, 0, 160)
    )
    sdraw.rounded_rectangle(
        [phone_x - 4, phone_y + 12, phone_x + phone_w + 4, phone_y + phone_h + 16],
        radius=corner_radius + 2,
        fill=(0, 0, 0, 200)
    )
    shadow = shadow.filter(ImageFilter.GaussianBlur(35))
    canvas = Image.alpha_composite(canvas, shadow)
    
    # Outer Phone Body (dark metallic frame)
    phone_body = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    pdraw = ImageDraw.Draw(phone_body)
    pdraw.rounded_rectangle(
        [phone_x, phone_y, phone_x + phone_w, phone_y + phone_h],
        radius=corner_radius,
        fill=(22, 28, 34, 255),
        outline=(60, 75, 85, 255),
        width=4
    )
    canvas = Image.alpha_composite(canvas, phone_body)
    
    # Inner Screen Size
    screen_w = phone_w - (bezel * 2)
    screen_h = phone_h - (bezel * 2)
    screen_x = phone_x + bezel
    screen_y = phone_y + bezel
    screen_radius = corner_radius - 12
    
    # Load and prepare app screenshot
    src_img = Image.open(source_img_path).convert("RGBA")
    # Resize screenshot to fit screen_w x screen_h
    resized_screen = src_img.resize((screen_w, screen_h), Image.Resampling.LANCZOS)
    
    # Create mask for rounded screen corners
    screen_mask = Image.new("L", (screen_w, screen_h), 0)
    mask_draw = ImageDraw.Draw(screen_mask)
    mask_draw.rounded_rectangle([0, 0, screen_w, screen_h], radius=screen_radius, fill=255)
    
    # Paste screenshot inside phone
    canvas.paste(resized_screen, (screen_x, screen_y), screen_mask)
    
    # Top Camera Punch-hole (Dynamic Island style pill or circle)
    notch = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    ndraw = ImageDraw.Draw(notch)
    notch_w = 120
    notch_h = 32
    notch_x = (width - notch_w) // 2
    notch_y = screen_y + 16
    ndraw.rounded_rectangle([notch_x, notch_y, notch_x + notch_w, notch_y + notch_h], radius=16, fill=(10, 10, 10, 255))
    # Subtle camera lens reflection
    ndraw.ellipse([notch_x + notch_w - 28, notch_y + 6, notch_x + notch_w - 8, notch_y + 26], fill=(20, 35, 50, 255))
    canvas = Image.alpha_composite(canvas, notch)
    
    # Outer Glossy Rim Stroke
    rim = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    rdraw = ImageDraw.Draw(rim)
    rdraw.rounded_rectangle(
        [screen_x, screen_y, screen_x + screen_w, screen_y + screen_h],
        radius=screen_radius,
        outline=(255, 255, 255, 30),
        width=2
    )
    canvas = Image.alpha_composite(canvas, rim)
    
    # Save output
    final_output = canvas.convert("RGB")
    final_output.save(output_path, "PNG", optimize=True)
    print(f"Generated {output_path} ({os.path.getsize(output_path)} bytes)")

def generate_all():
    out_dir = "playstore_assets/screenshots"
    os.makedirs(out_dir, exist_ok=True)
    
    sc_dir = "Screenshots"
    files = sorted(os.listdir(sc_dir))
    
    screens_config = [
        {
            "src": files[2], # Index 2: Home / Dashboard
            "pill": "DASHBOARD UTAMA",
            "title": "Statistik & Kuota Realtime",
            "subtitle": "Pantau riwayat blast, kuota pesan, dan perangkat aktif.",
            "out": "1_dashboard_stats.png"
        },
        {
            "src": files[8], # Index 8: Blast Screen
            "pill": "WHATSAPP BLAST",
            "title": "Kirim Broadcast Massal Cepat",
            "subtitle": "Kirim pesan terjadwal ke ratusan kontak secara otomatis.",
            "out": "2_whatsapp_blast.png"
        },
        {
            "src": files[11], # Index 11: Template Pesan
            "pill": "TEMPLATE PESAN",
            "title": "Template Dinamis & Variabel",
            "subtitle": "Kustomisasi pesan dengan nama pelanggan dan data invoice.",
            "out": "3_template_pesan.png"
        },
        {
            "src": files[15], # Index 15: Kontak & Grup
            "pill": "DATABASE KONTAK",
            "title": "Kelola Kontak & Grup Pelanggan",
            "subtitle": "Atur nomor pelanggan dalam kategori dan grup terstruktur.",
            "out": "4_kontak_manajemen.png"
        },
        {
            "src": files[19], # Index 19: Devices / Scanner
            "pill": "MULTI-DEVICE WA",
            "title": "Scan QR & Koneksi Seketika",
            "subtitle": "Hubungkan nomor WhatsApp Gateway dengan mudah dan stabil.",
            "out": "5_device_manager.png"
        }
    ]
    
    for cfg in screens_config:
        src_path = os.path.join(sc_dir, cfg["src"])
        out_path = os.path.join(out_dir, cfg["out"])
        make_screenshot_showcase(
            source_img_path=src_path,
            pill_text=cfg["pill"],
            title_text=cfg["title"],
            subtitle_text=cfg["subtitle"],
            output_path=out_path
        )

if __name__ == '__main__':
    generate_all()
