from PIL import Image

im = Image.open('playstore_assets/test_live_sc.png')
print("Current phone screen size:", im.size)
# Let's save a thumbnail
th = im.resize((300, int(300 * im.height / im.width)))
th.save('playstore_assets/live_thumb.jpg')
print("Saved playstore_assets/live_thumb.jpg")
