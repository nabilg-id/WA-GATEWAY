import os
import shutil

base = r'd:\PROJEK RIDIKC\WA-GATEWAY-main\PLAYSTORE_SUBMISSION_READY'

dirs = [
    os.path.join(base, '1_AAB_BUNDLE'),
    os.path.join(base, '2_APP_ICONS_AND_GRAPHICS'),
    os.path.join(base, '3_SCREENSHOTS_PHONE'),
    os.path.join(base, '4_SCREENSHOTS_TABLET'),
    os.path.join(base, '5_KEYSTORE_BACKUP'),
    os.path.join(base, '6_METADATA_DAN_TEXT')
]

for d in dirs:
    os.makedirs(d, exist_ok=True)

# 1. Copy AAB
aab_src = r'd:\PROJEK RIDIKC\WA-GATEWAY-main\flutter_app\build\app\outputs\bundle\release\app-release.aab'
if os.path.exists(aab_src):
    shutil.copy2(aab_src, os.path.join(base, '1_AAB_BUNDLE', 'WA-Blast_v1.0.0_release.aab'))
    print('AAB copied')

# 2. Copy Icons & Graphic
icon_src = r'd:\PROJEK RIDIKC\WA-GATEWAY-main\playstore_assets\app_icon_512x512.png'
feat_src = r'd:\PROJEK RIDIKC\WA-GATEWAY-main\playstore_assets\feature_graphic_1024x500.png'
if os.path.exists(icon_src):
    shutil.copy2(icon_src, os.path.join(base, '2_APP_ICONS_AND_GRAPHICS', 'app_icon_512x512.png'))
if os.path.exists(feat_src):
    shutil.copy2(feat_src, os.path.join(base, '2_APP_ICONS_AND_GRAPHICS', 'feature_graphic_1024x500.png'))
print('Icons copied')

# 3. Copy Phone Screenshots
sc_src = r'd:\PROJEK RIDIKC\WA-GATEWAY-main\playstore_assets\screenshots'
for f in os.listdir(sc_src):
    if f.endswith('.png'):
        shutil.copy2(os.path.join(sc_src, f), os.path.join(base, '3_SCREENSHOTS_PHONE', f))
print('Phone screenshots copied')

# 4. Copy Tablet Screenshots
tb_src = r'd:\PROJEK RIDIKC\WA-GATEWAY-main\playstore_assets\tablet'
for f in os.listdir(tb_src):
    if f.endswith('.png'):
        shutil.copy2(os.path.join(tb_src, f), os.path.join(base, '4_SCREENSHOTS_TABLET', f))
print('Tablet screenshots copied')

# 5. Copy Keystore
ks_src = r'd:\PROJEK RIDIKC\WA-GATEWAY-main\flutter_app\android\app\upload-keystore.jks'
if os.path.exists(ks_src):
    shutil.copy2(ks_src, os.path.join(base, '5_KEYSTORE_BACKUP', 'upload-keystore.jks'))
    print('Keystore copied')

print('ALL COPIED SUCCESSFULLY!')
