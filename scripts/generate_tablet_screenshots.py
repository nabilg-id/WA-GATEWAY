import os
from PIL import Image, ImageDraw, ImageFont, ImageFilter

def make_tablet_showcase(
    source_img_path,
    pill_text,
    title_text,
    subtitle_text,
    output_path,
    width=1600,
    height=2560
):
    # 1. Base Gradient Canvas (16:10 Tablet portrait)
    canvas = Image.new("RGBA", (width, height), (10, 18, 16, 255))
    draw = ImageDraw.Draw(canvas)
    
    # Smooth gradient
    for y in range(height):
        ratio = y / height
        r = int(9 * (1 - ratio) + 16 * ratio)
        g = int(20 * (1 - ratio) + 36 * ratio)
        b = int(17 * (1 - ratio) + 30 * ratio)
        draw.line([(0, y), (width, y)], fill=(r, g, b, 255))
        
    # Ambient top & center soft glow
    glow = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    glow_draw = ImageDraw.Draw(glow)
    glow_draw.ellipse([width//2 - 500, 300, width//2 + 500, 1200], fill=(37, 211, 102, 35))
    glow_draw.ellipse([width//2 - 300, 450, width//2 + 300, 1050], fill=(16, 185, 129, 40))
    glow = glow.filter(ImageFilter.GaussianBlur(80))
    canvas = Image.alpha_composite(canvas, glow)
    
    # 2. Typography Header
    text_canvas = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    tdraw = ImageDraw.Draw(text_canvas)
    
    font_bold = "C:/Windows/Fonts/segoeuib.ttf"
    font_reg = "C:/Windows/Fonts/segoeui.ttf"
    
    f_pill = ImageFont.truetype(font_bold, 32)
    f_title = ImageFont.truetype(font_bold, 72)
    f_sub = ImageFont.truetype(font_reg, 38)
    
    # Pill Tag
    pill_y = 120
    pill_bbox = tdraw.textbbox((0, 0), pill_text, font=f_pill)
    pill_tw = pill_bbox[2] - pill_bbox[0]
    pill_w = pill_tw + 56
    pill_h = 60
    pill_x = (width - pill_w) // 2
    
    tdraw.rounded_rectangle([pill_x, pill_y, pill_x + pill_w, pill_y + pill_h], radius=30,
                           fill=(37, 211, 102, 45), outline=(52, 211, 153, 190), width=2)
    tdraw.text((pill_x + 28, pill_y + 12), pill_text, fill=(52, 211, 153, 255), font=f_pill)
    
    # Title
    title_y = 215
    t_bbox = tdraw.textbbox((0, 0), title_text, font=f_title)
    t_tw = t_bbox[2] - t_bbox[0]
    tdraw.text(((width - t_tw) // 2, title_y), title_text, fill=(255, 255, 255, 255), font=f_title)
    
    # Subtitle
    sub_y = 315
    s_bbox = tdraw.textbbox((0, 0), subtitle_text, font=f_sub)
    s_tw = s_bbox[2] - s_bbox[0]
    tdraw.text(((width - s_tw) // 2, sub_y), subtitle_text, fill=(167, 243, 208, 240), font=f_sub)
    
    canvas = Image.alpha_composite(canvas, text_canvas)
    
    # 3. Tablet Device Mockup Frame
    tablet_w = 1360
    tablet_h = 1960
    tablet_x = (width - tablet_w) // 2
    tablet_y = 440
    corner_radius = 54
    bezel = 32
    
    # Drop Shadow
    shadow = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    sdraw = ImageDraw.Draw(shadow)
    sdraw.rounded_rectangle(
        [tablet_x - 14, tablet_y + 30, tablet_x + tablet_w + 14, tablet_y + tablet_h + 36],
        radius=corner_radius + 6,
        fill=(0, 0, 0, 180)
    )
    shadow = shadow.filter(ImageFilter.GaussianBlur(40))
    canvas = Image.alpha_composite(canvas, shadow)
    
    # Tablet Outer Chassis (Dark Slate Aluminum)
    tablet_body = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    pdraw = ImageDraw.Draw(tablet_body)
    pdraw.rounded_rectangle(
        [tablet_x, tablet_y, tablet_x + tablet_w, tablet_y + tablet_h],
        radius=corner_radius,
        fill=(22, 27, 34, 255),
        outline=(55, 65, 81, 255),
        width=5
    )
    canvas = Image.alpha_composite(canvas, tablet_body)
    
    # Screen Area
    screen_w = tablet_w - (bezel * 2)
    screen_h = tablet_h - (bezel * 2)
    screen_x = tablet_x + bezel
    screen_y = tablet_y + bezel
    screen_radius = corner_radius - 16
    
    # Screenshot inside tablet screen
    src_img = Image.open(source_img_path).convert("RGBA")
    resized_screen = src_img.resize((screen_w, screen_h), Image.Resampling.LANCZOS)
    
    screen_mask = Image.new("L", (screen_w, screen_h), 0)
    mask_draw = ImageDraw.Draw(screen_mask)
    mask_draw.rounded_rectangle([0, 0, screen_w, screen_h], radius=screen_radius, fill=255)
    
    canvas.paste(resized_screen, (screen_x, screen_y), screen_mask)
    
    # Tablet Camera in center top bezel
    cam = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    cdraw = ImageDraw.Draw(cam)
    cam_x = width // 2
    cam_y = tablet_y + (bezel // 2)
    cdraw.ellipse([cam_x - 8, cam_y - 8, cam_x + 8, cam_y + 8], fill=(12, 16, 22, 255), outline=(40, 50, 60, 255))
    cdraw.ellipse([cam_x - 4, cam_y - 4, cam_x + 4, cam_y + 4], fill=(25, 45, 65, 255))
    canvas = Image.alpha_composite(canvas, cam)
    
    # Screen inner subtle border
    rim = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    rdraw = ImageDraw.Draw(rim)
    rdraw.rounded_rectangle(
        [screen_x, screen_y, screen_x + screen_w, screen_y + screen_h],
        radius=screen_radius,
        outline=(255, 255, 255, 25),
        width=2
    )
    canvas = Image.alpha_composite(canvas, rim)
    
    # Save Output
    os.makedirs(os.path.dirname(output_path), exist_ok=True)
    final_output = canvas.convert("RGB")
    final_output.save(output_path, "PNG", optimize=True)
    print(f"Generated {output_path} ({os.path.getsize(output_path)} bytes)")

def generate_tablets():
    out_dir = "playstore_assets/tablet"
    os.makedirs(out_dir, exist_ok=True)
    
    sc_dir = "Screenshots"
    files = sorted(os.listdir(sc_dir))
    
    tablet_configs = [
        {
            "src": files[2],
            "pill": "TABLET EXPERIENCE",
            "title": "Dashboard Lengkap di Layar Besar",
            "subtitle": "Pantau analitik pesan, status server, dan kuota lebih leluasa.",
            "out": "1_tablet_dashboard.png"
        },
        {
            "src": files[8],
            "pill": "BROADCAST MASSAL",
            "title": "Kirim Blast Terjadwal Cepat",
            "subtitle": "Otomasi pengiriman WhatsApp ke ratusan kontak secara efisien.",
            "out": "2_tablet_blast.png"
        },
        {
            "src": files[11],
            "pill": "TEMPLATE MANAGER",
            "title": "Kustomisasi Template & Pesan",
            "subtitle": "Kelola pesan dinamis dengan variabel personalisasi pelanggan.",
            "out": "3_tablet_template.png"
        },
        {
            "src": files[19],
            "pill": "MULTI-DEVICE",
            "title": "Scan QR & Manajemen Perangkat",
            "subtitle": "Koneksi gateway instan dan pemantauan sesi WhatsApp multi-device.",
            "out": "4_tablet_device.png"
        }
    ]
    
    for cfg in tablet_configs:
        src_path = os.path.join(sc_dir, cfg["src"])
        out_path = os.path.join(out_dir, cfg["out"])
        make_tablet_showcase(
            source_img_path=src_path,
            pill_text=cfg["pill"],
            title_text=cfg["title"],
            subtitle_text=cfg["subtitle"],
            output_path=out_path
        )

if __name__ == '__main__':
    generate_tablets()
