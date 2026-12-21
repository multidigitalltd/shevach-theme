| Lang | Page | HTTP | H1 | Scripts | CSS | Requests | KB | DB queries | Ours | Server ms |
|---|---|---|---|---|---|---|---|---|---|---|
| EN | home | 200 | 1 | 6 | 2 | 53 | 996 | 103 | 77 | 76 |
| EN | shop | 200 | 1 | 6 | 2 | 68 | 1139 | 187 | 149 | 146 |
| EN | category | 200 | 1 | 6 | 2 | 68 | 1260 | 116 | 74 | 123 |
| EN | category page 2 | 200 | 1 | 6 | 2 | 68 | 1228 | 117 | 75 | 118 |
| EN | sub-category | 200 | 1 | 6 | 2 | 64 | 1058 | 116 | 75 | 113 |
| EN | product (simple) | 200 | 1 | 6 | 2 | 35 | 691 | 112 | 83 | 88 |
| EN | product (variable) | 200 | 1 | 6 | 2 | 36 | 672 | 108 | 79 | 90 |
| EN | search | 200 | 1 | 6 | 2 | 47 | 839 | 116 | 77 | 147 |
| EN | about | 200 | 1 | 4 | 2 | 23 | 583 | 51 | 23 | 57 |
| EN | contact | 200 | 1 | 4 | 2 | 22 | 508 | 48 | 20 | 53 |
| EN | accessibility | 200 | 1 | 4 | 2 | 22 | 509 | 49 | 21 | 51 |
| EN | privacy | 200 | 1 | 4 | 2 | 21 | 374 | 50 | 22 | 58 |
| EN | promotions | 200 | 1 | 6 | 2 | 31 | 701 | 78 | 50 | 70 |
| EN | delivery | 200 | 1 | 5 | 2 | 23 | 509 | 58 | 30 | 53 |
| EN | 404 | 404 | 1 | 5 | 2 | 28 | 624 | 47 | 19 | 55 |
| EN | cart (empty) | 200 | 1 | 15 | 3 | 34 | 586 | 64 | 28 | 67 |
| EN | cart (with product) | 200 | 1 | 15 | 3 | 90 | 1577 | 64 | 28 | 67 |
| EN | checkout (with product) | 200 | 1 | 16 | 3 | 91 | 1567 | 69 | 33 | 66 |
| EN | my account (login) | 200 | 1 | 13 | 3 | 32 | 581 | 53 | 25 | 53 |
| HE | home | 200 | 1 | 6 | 2 | 53 | 997 | 110 | 84 | 87 |
| HE | shop | 200 | 1 | 6 | 2 | 68 | 1140 | 126 | 87 | 116 |
| HE | category | 200 | 1 | 6 | 2 | 68 | 1261 | 122 | 82 | 133 |
| HE | category page 2 | 200 | 1 | 6 | 2 | 68 | 1230 | 123 | 83 | 125 |
| HE | sub-category | 200 | 1 | 6 | 2 | 64 | 1059 | 128 | 89 | 134 |
| HE | product (simple) | 200 | 1 | 6 | 2 | 35 | 703 | 102 | 73 | 80 |
| HE | product (variable) | 200 | 1 | 6 | 2 | 36 | 953 | 105 | 76 | 100 |
| HE | search | 200 | 1 | 6 | 2 | 47 | 840 | 101 | 64 | 100 |
| HE | about | 200 | 1 | 4 | 2 | 23 | 584 | 59 | 30 | 61 |
| HE | contact | 200 | 1 | 4 | 2 | 22 | 509 | 56 | 27 | 59 |
| HE | accessibility | 200 | 1 | 4 | 2 | 22 | 510 | 57 | 28 | 66 |
| HE | privacy | 200 | 1 | 4 | 2 | 21 | 374 | 55 | 27 | 70 |
| HE | promotions | 200 | 1 | 6 | 2 | 31 | 702 | 92 | 63 | 86 |
| HE | delivery | 200 | 1 | 5 | 2 | 23 | 510 | 66 | 37 | 63 |
| HE | 404 | 404 | 1 | 5 | 2 | 28 | 624 | 54 | 26 | 58 |
| HE | cart (empty) | 200 | 1 | 15 | 3 | 34 | 587 | 73 | 36 | 72 |
| HE | cart (with product) | 200 | 1 | 15 | 3 | 90 | 1577 | 73 | 36 | 72 |
| HE | checkout (with product) | 200 | 1 | 16 | 3 | 91 | 1568 | 79 | 42 | 62 |
| HE | my account (login) | 200 | 1 | 13 | 3 | 32 | 582 | 61 | 32 | 52 |

**603 passed, 0 failed, 88 notes.**

Notes:

- images not WebP/AVIF (media library; converted on live by the image optimiser) — 38× (EN home, EN shop, EN category, EN category page 2, EN sub-category, EN product (simple), …)
- no meta description (Yoast adds it on live) — 28× (EN home, EN shop, EN category, EN category page 2, EN sub-category, EN product (simple), …)
- no canonical (WordPress prints it on single pages only; Yoast adds it on live) — 10× (EN shop, EN category, EN category page 2, EN sub-category, EN search, HE shop, …)
- no hreflang on search results (not indexed) — 2× (EN search, HE search)
- scripts without defer (WooCommerce) — 8× (EN cart (empty), EN cart (with product), EN checkout (with product), EN my account (login), HE cart (empty), HE cart (with product), …)
- PHP notices from core/plugins — 2× (EN promotions, HE promotions)
