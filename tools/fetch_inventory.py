"""Fetch the public content inventory of the live site (both languages).

Usage: python3 -I tools/fetch_inventory.py OUT_DIR
Writes raw Store API / WP REST dumps (JSON) and a URL inventory CSV.
Public data only — no customers or orders.
"""
import csv
import json
import os
import sys
import time
import urllib.request

BASE = "https://shevachfruitstore.co.il"
UA = "Mozilla/5.0 (X11; Linux x86_64) Chrome/130 shevach-theme-dev"


def get(url):
    req = urllib.request.Request(url, headers={"User-Agent": UA})
    for attempt in range(4):
        try:
            with urllib.request.urlopen(req, timeout=60) as r:
                return json.load(r), r.headers
        except Exception as exc:  # noqa: BLE001
            if attempt == 3:
                raise
            time.sleep(2 * (attempt + 1))
            print("retry", url, exc, file=sys.stderr)


def paged(path, lang):
    out, page = [], 1
    sep = "&" if "?" in path else "?"
    while True:
        data, headers = get(f"{BASE}{path}{sep}per_page=100&page={page}&lang={lang}")
        out.extend(data)
        total_pages = int(headers.get("X-WP-TotalPages") or 1)
        if page >= total_pages or not data:
            return out
        page += 1


def main(out_dir):
    os.makedirs(out_dir, exist_ok=True)
    rows = []
    for lang in ("en", "he"):
        sets = {
            "store_products": "/wp-json/wc/store/v1/products",
            "products": "/wp-json/wp/v2/product?_fields=id,slug,link,title,date_gmt,menu_order,product_cat,featured_media,status",
            "product_cat": "/wp-json/wp/v2/product_cat?_fields=id,slug,link,name,parent,count,description",
            "pages": "/wp-json/wp/v2/pages?_fields=id,slug,link,title,parent,template,menu_order",
        }
        for name, path in sets.items():
            data = paged(path, lang)
            with open(os.path.join(out_dir, f"{name}_{lang}.json"), "w", encoding="utf-8") as fh:
                json.dump(data, fh, ensure_ascii=False)
            print(lang, name, len(data))
            if name == "store_products":
                continue
            for item in data:
                title = item.get("name") or (item.get("title") or {}).get("rendered", "")
                rows.append([lang, name, item["id"], item.get("slug", ""), item.get("link", ""), title])
    with open(os.path.join(out_dir, "url_inventory.csv"), "w", newline="", encoding="utf-8") as fh:
        w = csv.writer(fh)
        w.writerow(["lang", "type", "id", "slug", "url", "title"])
        w.writerows(rows)


if __name__ == "__main__":
    main(sys.argv[1])
