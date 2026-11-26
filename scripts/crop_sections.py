import os
from PIL import Image

indices = [0, 2, 3, 4, 8, 11, 15, 19]
files = sorted(os.listdir('Screenshots'))

for idx in indices:
    if idx < len(files):
        fname = files[idx]
        im = Image.open(os.path.join('Screenshots', fname))
        print(f"[{idx}] {fname}")
        # Crop title bar area (roughly y=140..280, x=50..900)
        title_crop = im.crop((50, 140, 900, 280))
        # Crop mid card area (roughly y=350..700, x=50..1150)
        card_crop = im.crop((50, 350, 1150, 700))
        os.makedirs("scripts/crops", exist_ok=True)
        title_crop.save(f"scripts/crops/title_{idx}.png")
        card_crop.save(f"scripts/crops/card_{idx}.png")
