| Lang | Page | HTTP | H1 | Scripts | CSS | Requests | KB | DB queries | Ours | Server ms |
|---|---|---|---|---|---|---|---|---|---|---|
| EN | home | 200 | 1 | 6 | 2 | 53 | 996 | 104 | 77 | 97 |
| EN | shop | 200 | 1 | 6 | 2 | 68 | 1139 | 188 | 149 | 152 |
| EN | category | 200 | 1 | 6 | 2 | 68 | 1260 | 117 | 74 | 147 |
| EN | category page 2 | 200 | 1 | 6 | 2 | 68 | 1228 | 118 | 75 | 122 |
| EN | sub-category | 200 | 1 | 6 | 2 | 64 | 1058 | 117 | 75 | 125 |
| EN | product (simple) | 200 | 1 | 6 | 2 | 35 | 687 | 104 | 74 | 98 |
| EN | product (variable) | 200 | 1 | 6 | 2 | 36 | 688 | 99 | 69 | 97 |
| EN | search | 200 | 1 | 6 | 2 | 47 | 839 | 124 | 86 | 102 |
| EN | about | 200 | 1 | 4 | 2 | 23 | 583 | 52 | 23 | 71 |
| EN | contact | 200 | 1 | 4 | 2 | 22 | 508 | 49 | 20 | 68 |
| EN | accessibility | 200 | 1 | 4 | 2 | 22 | 509 | 50 | 21 | 73 |
| EN | privacy | 200 | 1 | 4 | 2 | 21 | 374 | 51 | 22 | 76 |
| EN | promotions | 200 | 1 | 6 | 2 | 31 | 701 | 79 | 50 | 78 |
| EN | delivery | 200 | 1 | 5 | 2 | 23 | 509 | 59 | 30 | 66 |
| EN | 404 | 404 | 1 | 5 | 2 | 28 | 624 | 48 | 19 | 65 |
| EN | cart (empty) | 200 | 1 | 15 | 3 | 34 | 586 | 65 | 28 | 62 |
| EN | cart (with product) | 200 | 1 | 15 | 3 | 90 | 1576 | 65 | 28 | 62 |
| EN | checkout (with product) | 200 | 1 | 16 | 3 | 91 | 1567 | 70 | 33 | 89 |
| EN | my account (login) | 200 | 1 | 13 | 3 | 32 | 581 | 54 | 25 | 59 |
| HE | home | 200 | 1 | 6 | 2 | 53 | 997 | 111 | 84 | 101 |
| HE | shop | 200 | 1 | 6 | 2 | 68 | 1140 | 127 | 87 | 174 |
| HE | category | 200 | 1 | 6 | 2 | 68 | 1261 | 123 | 82 | 129 |
| HE | category page 2 | 200 | 1 | 6 | 2 | 68 | 1230 | 126 | 83 | 234 |
| HE | sub-category | 200 | 1 | 6 | 2 | 64 | 1059 | 128 | 89 | 116 |
| HE | product (simple) | 200 | 1 | 6 | 2 | 35 | 710 | 93 | 64 | 86 |
| HE | product (variable) | 200 | 1 | 6 | 2 | 36 | 655 | 107 | 78 | 98 |
| HE | search | 200 | 1 | 6 | 2 | 47 | 840 | 101 | 64 | 105 |
| HE | about | 200 | 1 | 4 | 2 | 23 | 584 | 59 | 30 | 57 |
| HE | contact | 200 | 1 | 4 | 2 | 22 | 509 | 56 | 27 | 75 |
| HE | accessibility | 200 | 1 | 4 | 2 | 22 | 510 | 57 | 28 | 63 |
| HE | privacy | 200 | 1 | 4 | 2 | 21 | 374 | 55 | 27 | 79 |
| HE | promotions | 200 | 1 | 6 | 2 | 31 | 702 | 92 | 63 | 81 |
| HE | delivery | 200 | 1 | 5 | 2 | 23 | 510 | 66 | 37 | 73 |
| HE | 404 | 404 | 1 | 5 | 2 | 28 | 624 | 54 | 26 | 68 |
| HE | cart (empty) | 200 | 1 | 15 | 3 | 34 | 587 | 73 | 36 | 81 |
| HE | cart (with product) | 200 | 1 | 15 | 3 | 90 | 1577 | 73 | 36 | 81 |
| HE | checkout (with product) | 200 | 1 | 16 | 3 | 91 | 1567 | 79 | 42 | 91 |
| HE | my account (login) | 200 | 1 | 13 | 3 | 32 | 582 | 61 | 32 | 69 |

**603 passed, 0 failed, 88 notes.**

Notes:

- images not WebP/AVIF (media library; converted on live by the image optimiser) — 38× (EN home, EN shop, EN category, EN category page 2, EN sub-category, EN product (simple), …)
- no meta description (Yoast adds it on live) — 28× (EN home, EN shop, EN category, EN category page 2, EN sub-category, EN product (simple), …)
- no canonical (WordPress prints it on single pages only; Yoast adds it on live) — 10× (EN shop, EN category, EN category page 2, EN sub-category, EN search, HE shop, …)
- no hreflang on search results (not indexed) — 2× (EN search, HE search)
- scripts without defer (WooCommerce) — 8× (EN cart (empty), EN cart (with product), EN checkout (with product), EN my account (login), HE cart (empty), HE cart (with product), …)
- PHP notices from core/plugins — 2× (EN promotions, HE promotions)
