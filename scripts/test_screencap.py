import subprocess

try:
    res = subprocess.run(
        ["adb", "-s", "d8fed558", "exec-out", "screencap", "-p"],
        capture_output=True,
        timeout=10
    )
    if res.returncode == 0 and len(res.stdout) > 1000:
        with open("playstore_assets/test_live_sc.png", "wb") as f:
            f.write(res.stdout)
        print("Screencap SUCCESS! Size:", len(res.stdout))
    else:
        print("Screencap failed:", res.stderr)
except Exception as e:
    print("Error:", e)
