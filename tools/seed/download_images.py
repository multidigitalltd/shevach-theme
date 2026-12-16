"""Download product images listed in the Store API dump (dev seed only).

Usage: python3 -I tools/seed/download_images.py DATA_DIR
Saves to DATA_DIR/images/<image id>.<ext>. Skips files already present.
"""
import concurrent.futures as cf
import json
import os
import sys
import urllib.parse
import urllib.request

UA = "Mozilla/5.0 (X11; Linux x86_64) Chrome/130 shevach-theme-dev"
EXT = {"image/jpeg": "jpg", "image/png": "png", "image/webp": "webp", "image/gif": "gif"}


def fetch(item, out):
    img_id, url = item
    if any(os.path.exists(os.path.join(out, f"{img_id}.{e}")) for e in EXT.values()):
        return "skip"
    url = urllib.parse.quote(url, safe=":/?&=%#")
    req = urllib.request.Request(url, headers={"User-Agent": UA})
    with urllib.request.urlopen(req, timeout=60) as r:
        ext = EXT.get(r.headers.get_content_type(), "jpg")
        data = r.read()
    with open(os.path.join(out, f"{img_id}.{ext}"), "wb") as fh:
        fh.write(data)
    return "ok"


def main(data_dir):
    out = os.path.join(data_dir, "images")
    os.makedirs(out, exist_ok=True)
    products = json.load(open(os.path.join(data_dir, "store_products_en.json"), encoding="utf-8"))
    items = {}
    for p in products:
        for img in p["images"]:
            items[img["id"]] = img["src"]
    results = {"ok": 0, "skip": 0, "fail": 0}
    with cf.ThreadPoolExecutor(max_workers=8) as pool:
        futs = {pool.submit(fetch, it, out): it for it in items.items()}
        for f in cf.as_completed(futs):
            try:
                results[f.result()] += 1
            except Exception as exc:  # noqa: BLE001
                results["fail"] += 1
                print("fail", futs[f][0], exc, file=sys.stderr)
    print(results)


if __name__ == "__main__":
    main(sys.argv[1])
