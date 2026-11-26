import os
from PIL import Image

sc_dir = 'Screenshots'
files = sorted([f for f in os.listdir(sc_dir) if f.endswith('.png')])

for i, f in enumerate(files):
    im = Image.open(os.path.join(sc_dir, f))
    # Let's save a low-res thumbnail so we can understand what is on them
    thumb = im.resize((300, int(300 * im.height / im.width)))
    os.makedirs("scripts/thumbs", exist_ok=True)
    thumb.save(f"scripts/thumbs/thumb_{i}_{f}")

print("Saved thumbnails for 21 screenshots")
