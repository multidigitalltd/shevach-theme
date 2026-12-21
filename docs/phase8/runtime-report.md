| Lang | Page | HTTP | H1 | Scripts | CSS | Requests | KB | DB queries | Ours | Server ms |
|---|---|---|---|---|---|---|---|---|---|---|
| EN | home | 200 | 1 | 6 | 2 | 53 | 996 | 104 | 77 | 147 |
| EN | shop | 200 | 1 | 6 | 2 | 68 | 1139 | 188 | 149 | 252 |
| EN | category | 200 | 1 | 6 | 2 | 68 | 1260 | 117 | 74 | 226 |
| EN | category page 2 | 200 | 1 | 6 | 2 | 68 | 1228 | 118 | 75 | 198 |
| EN | sub-category | 200 | 1 | 6 | 2 | 64 | 1058 | 117 | 75 | 190 |
| EN | product (simple) | 200 | 1 | 6 | 2 | 35 | 701 | 114 | 84 | 151 |
| EN | product (variable) | 200 | 1 | 6 | 2 | 36 | 693 | 89 | 59 | 154 |
| EN | search | 200 | 1 | 6 | 2 | 47 | 839 | 115 | 77 | 145 |
| EN | about | 200 | 1 | 4 | 2 | 23 | 583 | 51 | 22 | 101 |
| EN | contact | 200 | 1 | 4 | 2 | 22 | 508 | 49 | 20 | 87 |
| EN | accessibility | 200 | 1 | 4 | 2 | 22 | 509 | 49 | 20 | 88 |
| EN | privacy | 200 | 1 | 4 | 2 | 21 | 374 | 50 | 21 | 158 |
| EN | promotions | 200 | 1 | 6 | 2 | 31 | 701 | 79 | 50 | 148 |
| EN | delivery | 200 | 1 | 5 | 2 | 23 | 509 | 59 | 30 | 98 |
| EN | 404 | 404 | 1 | 5 | 2 | 28 | 624 | 50 | 19 | 222 |
| EN | cart (empty) | 200 | 1 | 15 | 3 | 34 | 586 | 63 | 27 | 134 |
| EN | cart (with product) | 200 | 1 | 15 | 3 | 90 | 1577 | 63 | 27 | 134 |
| EN | checkout (with product) | 200 | 1 | 16 | 3 | 91 | 1567 | 68 | 32 | 125 |
| EN | my account (login) | 200 | 1 | 13 | 3 | 32 | 581 | 52 | 24 | 79 |
| HE | home | 200 | 1 | 6 | 2 | 53 | 997 | 110 | 84 | 137 |
| HE | shop | 200 | 1 | 6 | 2 | 68 | 1140 | 126 | 87 | 214 |
| HE | category | 200 | 1 | 6 | 2 | 68 | 1261 | 122 | 82 | 213 |
| HE | category page 2 | 200 | 1 | 6 | 2 | 68 | 1230 | 123 | 83 | 190 |
| HE | sub-category | 200 | 1 | 6 | 2 | 64 | 1059 | 128 | 89 | 231 |
| HE | product (simple) | 200 | 1 | 6 | 2 | 35 | 675 | 111 | 82 | 126 |
| HE | product (variable) | 200 | 1 | 6 | 2 | 36 | 669 | 106 | 77 | 147 |
| HE | search | 200 | 1 | 6 | 2 | 47 | 840 | 101 | 64 | 151 |
| HE | about | 200 | 1 | 4 | 2 | 23 | 584 | 58 | 29 | 103 |
| HE | contact | 200 | 1 | 4 | 2 | 22 | 509 | 56 | 27 | 106 |
| HE | accessibility | 200 | 1 | 4 | 2 | 22 | 510 | 56 | 27 | 99 |
| HE | privacy | 200 | 1 | 4 | 2 | 21 | 374 | 54 | 26 | 104 |
| HE | promotions | 200 | 1 | 6 | 2 | 31 | 702 | 92 | 63 | 130 |
| HE | delivery | 200 | 1 | 5 | 2 | 23 | 510 | 66 | 37 | 117 |
| HE | 404 | 404 | 1 | 5 | 2 | 28 | 624 | 54 | 26 | 99 |
| HE | cart (empty) | 200 | 1 | 15 | 3 | 34 | 587 | 72 | 35 | 119 |
| HE | cart (with product) | 200 | 1 | 15 | 3 | 90 | 1577 | 72 | 35 | 119 |
| HE | checkout (with product) | 200 | 1 | 16 | 3 | 91 | 1567 | 78 | 41 | 98 |
| HE | my account (login) | 200 | 1 | 13 | 3 | 32 | 582 | 60 | 31 | 98 |

**603 passed, 0 failed, 88 notes.**

Notes:

- images not WebP/AVIF (media library; converted on live by the image optimiser) — 38× (EN home, EN shop, EN category, EN category page 2, EN sub-category, EN product (simple), …)
- no meta description (Yoast adds it on live) — 28× (EN home, EN shop, EN category, EN category page 2, EN sub-category, EN product (simple), …)
- no canonical (WordPress prints it on single pages only; Yoast adds it on live) — 10× (EN shop, EN category, EN category page 2, EN sub-category, EN search, HE shop, …)
- no hreflang on search results (not indexed) — 2× (EN search, HE search)
- scripts without defer (WooCommerce) — 8× (EN cart (empty), EN cart (with product), EN checkout (with product), EN my account (login), HE cart (empty), HE cart (with product), …)
- PHP notices from core/plugins — 2× (EN promotions, HE promotions)
