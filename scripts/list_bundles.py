import json

import os
import json
from pathlib import Path

bundle_file = Path(os.environ.get("USERPROFILE", "")) / ".agents" / "agentic-awesome-skills" / "data" / "editorial-bundles.json"

if not bundle_file.exists():
    print(f"File not found: {bundle_file}")
else:
    with open(bundle_file, "r", encoding="utf-8") as f:
        d = json.load(f)

    print(f"Total Bundles: {len(d.get('bundles', []))}")
    for b in d.get("bundles", []):
        print(f"[{b.get('id')}] {b.get('name')} ({len(b.get('skills', []))} skills)")
