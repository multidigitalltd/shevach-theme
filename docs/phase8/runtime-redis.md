| Lang | Page | HTTP | H1 | Scripts | CSS | Requests | KB | DB queries | Ours | Server ms |
|---|---|---|---|---|---|---|---|---|---|---|
| EN | home | 200 | 1 | 6 | 2 | 53 | 997 | 5 | 2 | 109 |
| EN | shop | 200 | 1 | 6 | 2 | 68 | 1139 | 65 | 53 | 190 |
| EN | category | 200 | 1 | 6 | 2 | 68 | 1260 | 44 | 32 | 188 |
| EN | category page 2 | 200 | 1 | 6 | 2 | 68 | 1228 | 53 | 44 | 244 |
| EN | sub-category | 200 | 1 | 6 | 2 | 64 | 1058 | 43 | 31 | 207 |
| EN | product (simple) | 200 | 1 | 6 | 2 | 35 | 684 | 5 | 2 | 94 |
| EN | product (variable) | 200 | 1 | 6 | 2 | 36 | 678 | 11 | 8 | 111 |
| EN | search | 200 | 1 | 6 | 2 | 47 | 839 | 15 | 8 | 139 |
| EN | about | 200 | 1 | 4 | 2 | 23 | 583 | 4 | 1 | 77 |
| EN | contact | 200 | 1 | 4 | 2 | 22 | 508 | 4 | 1 | 61 |
| EN | accessibility | 200 | 1 | 4 | 2 | 22 | 509 | 4 | 1 | 64 |
| EN | privacy | 200 | 1 | 4 | 2 | 21 | 374 | 5 | 1 | 94 |
| EN | 404 | 404 | 1 | 5 | 2 | 28 | 624 | 6 | 0 | 89 |
| EN | cart (empty) | 200 | 1 | 15 | 3 | 34 | 586 | 3 | 0 | 101 |
| EN | cart (with product) | 200 | 1 | 15 | 3 | 90 | 1577 | 3 | 0 | 101 |
| EN | checkout (with product) | 200 | 1 | 16 | 3 | 91 | 1567 | 4 | 0 | 98 |
| EN | my account (login) | 200 | 1 | 13 | 3 | 32 | 581 | 2 | 0 | 67 |
| HE | home | 200 | 1 | 6 | 2 | 53 | 998 | 2 | 0 | 101 |
| HE | shop | 200 | 1 | 6 | 2 | 68 | 1140 | 5 | 2 | 212 |
| HE | category | 200 | 1 | 6 | 2 | 68 | 1261 | 3 | 1 | 206 |
| HE | category page 2 | 200 | 1 | 6 | 2 | 68 | 1230 | 2 | 0 | 183 |
| HE | sub-category | 200 | 1 | 6 | 2 | 64 | 1059 | 3 | 1 | 192 |
| HE | product (simple) | 200 | 1 | 6 | 2 | 35 | 714 | 2 | 0 | 104 |
| HE | product (variable) | 200 | 1 | 6 | 2 | 36 | 701 | 3 | 1 | 102 |
| HE | search | 200 | 1 | 6 | 2 | 47 | 840 | 2 | 0 | 127 |
| HE | about | 200 | 1 | 4 | 2 | 23 | 584 | 3 | 0 | 86 |
| HE | contact | 200 | 1 | 4 | 2 | 22 | 509 | 3 | 0 | 62 |
| HE | accessibility | 200 | 1 | 4 | 2 | 22 | 510 | 3 | 0 | 87 |
| HE | privacy | 200 | 1 | 4 | 2 | 21 | 374 | 2 | 0 | 76 |
| HE | 404 | 404 | 1 | 5 | 2 | 28 | 624 | 4 | 2 | 94 |
| HE | cart (empty) | 200 | 1 | 15 | 3 | 34 | 587 | 3 | 0 | 105 |
| HE | cart (with product) | 200 | 1 | 15 | 3 | 90 | 1578 | 3 | 0 | 105 |
| HE | checkout (with product) | 200 | 1 | 16 | 3 | 90 | 1568 | 3 | 0 | 105 |
| HE | my account (login) | 200 | 1 | 13 | 3 | 32 | 582 | 2 | 0 | 81 |

**535 passed, 0 failed, 78 notes.**

Notes:

- images not WebP/AVIF (media library; converted on live by the image optimiser) — 34× (EN home, EN shop, EN category, EN category page 2, EN sub-category, EN product (simple), …)
- no meta description (Yoast adds it on live) — 24× (EN home, EN shop, EN category, EN category page 2, EN sub-category, EN product (simple), …)
- no canonical (WordPress prints it on single pages only; Yoast adds it on live) — 10× (EN shop, EN category, EN category page 2, EN sub-category, EN search, HE shop, …)
- no hreflang on search results (not indexed) — 2× (EN search, HE search)
- scripts without defer (WooCommerce) — 8× (EN cart (empty), EN cart (with product), EN checkout (with product), EN my account (login), HE cart (empty), HE cart (with product), …)
