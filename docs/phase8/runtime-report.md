| Lang | Page | HTTP | H1 | Scripts | CSS | Requests | KB | DB queries | Ours | Server ms |
|---|---|---|---|---|---|---|---|---|---|---|
| EN | home | 200 | 1 | 6 | 2 | 53 | 997 | 113 | 77 | 126 |
| EN | shop | 200 | 1 | 6 | 2 | 68 | 1139 | 199 | 149 | 324 |
| EN | category | 200 | 1 | 6 | 2 | 68 | 1260 | 124 | 74 | 162 |
| EN | category page 2 | 200 | 1 | 6 | 2 | 68 | 1228 | 125 | 75 | 184 |
| EN | sub-category | 200 | 1 | 6 | 2 | 64 | 1058 | 124 | 75 | 180 |
| EN | product (simple) | 200 | 1 | 6 | 2 | 35 | 695 | 109 | 72 | 146 |
| EN | product (variable) | 200 | 1 | 6 | 2 | 36 | 971 | 96 | 59 | 127 |
| EN | search | 200 | 1 | 6 | 2 | 47 | 839 | 131 | 86 | 175 |
| EN | about | 200 | 1 | 4 | 2 | 23 | 583 | 59 | 23 | 99 |
| EN | contact | 200 | 1 | 4 | 2 | 22 | 508 | 56 | 20 | 91 |
| EN | accessibility | 200 | 1 | 4 | 2 | 22 | 509 | 57 | 21 | 93 |
| EN | privacy | 200 | 1 | 4 | 2 | 21 | 374 | 58 | 22 | 98 |
| EN | 404 | 404 | 1 | 5 | 2 | 28 | 624 | 55 | 19 | 88 |
| EN | cart (empty) | 200 | 1 | 15 | 3 | 34 | 586 | 72 | 28 | 146 |
| EN | cart (with product) | 200 | 1 | 15 | 3 | 90 | 1577 | 72 | 28 | 146 |
| EN | checkout (with product) | 200 | 1 | 16 | 3 | 91 | 1567 | 77 | 33 | 121 |
| EN | my account (login) | 200 | 1 | 13 | 3 | 32 | 581 | 61 | 25 | 88 |
| HE | home | 200 | 1 | 6 | 2 | 53 | 998 | 118 | 84 | 140 |
| HE | shop | 200 | 1 | 6 | 2 | 68 | 1140 | 134 | 87 | 232 |
| HE | category | 200 | 1 | 6 | 2 | 68 | 1261 | 130 | 82 | 219 |
| HE | category page 2 | 200 | 1 | 6 | 2 | 68 | 1229 | 131 | 83 | 244 |
| HE | sub-category | 200 | 1 | 6 | 2 | 64 | 1059 | 136 | 89 | 209 |
| HE | product (simple) | 200 | 1 | 6 | 2 | 35 | 731 | 107 | 70 | 150 |
| HE | product (variable) | 200 | 1 | 6 | 2 | 36 | 962 | 124 | 87 | 160 |
| HE | search | 200 | 1 | 6 | 2 | 47 | 840 | 109 | 64 | 148 |
| HE | about | 200 | 1 | 4 | 2 | 23 | 584 | 67 | 30 | 88 |
| HE | contact | 200 | 1 | 4 | 2 | 22 | 509 | 64 | 27 | 86 |
| HE | accessibility | 200 | 1 | 4 | 2 | 22 | 510 | 65 | 28 | 80 |
| HE | privacy | 200 | 1 | 4 | 2 | 21 | 374 | 63 | 27 | 96 |
| HE | 404 | 404 | 1 | 5 | 2 | 28 | 624 | 62 | 26 | 91 |
| HE | cart (empty) | 200 | 1 | 15 | 3 | 34 | 587 | 79 | 34 | 109 |
| HE | cart (with product) | 200 | 1 | 15 | 3 | 90 | 1578 | 79 | 34 | 109 |
| HE | checkout (with product) | 200 | 1 | 16 | 3 | 91 | 1568 | 85 | 40 | 88 |
| HE | my account (login) | 200 | 1 | 13 | 3 | 32 | 582 | 69 | 32 | 90 |

**535 passed, 0 failed, 78 notes.**

Notes:

- images not WebP/AVIF (media library; converted on live by the image optimiser) — 34× (EN home, EN shop, EN category, EN category page 2, EN sub-category, EN product (simple), …)
- no meta description (Yoast adds it on live) — 24× (EN home, EN shop, EN category, EN category page 2, EN sub-category, EN product (simple), …)
- no canonical (WordPress prints it on single pages only; Yoast adds it on live) — 10× (EN shop, EN category, EN category page 2, EN sub-category, EN search, HE shop, …)
- no hreflang on search results (not indexed) — 2× (EN search, HE search)
- scripts without defer (WooCommerce) — 8× (EN cart (empty), EN cart (with product), EN checkout (with product), EN my account (login), HE cart (empty), HE cart (with product), …)
