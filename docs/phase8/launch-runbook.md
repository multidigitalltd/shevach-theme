# ספר העלייה לאוויר — שבח

האתר החי נשאר כמו שהוא עד יום העלייה. ביום העלייה מתקינים ומפעילים רק את **התבנית והתוסף**, ומריצים את ההעברה מ-WPML על מסד הנתונים של האתר החי. **את מסד הנתונים של staging לא מעלים לאתר החי אף פעם**, כי באתר החי יש הזמנות ולקוחות חדשים מאז השכפול.

הסדר:

1. הכנות אצל האחסון וב-Cloudflare (אפשר כמה ימים לפני).
2. חזרה גנרלית מלאה על staging, עם מדידת זמנים.
3. יום העלייה, במצב תחזוקה.
4. בדיקות go / no-go, עדיין במצב תחזוקה.
5. פתיחת האתר ומעקב.

---

## 1. הכנות (לפני יום העלייה)

### אחסון (FlyWP)

| פריט | למה | איך בודקים |
|---|---|---|
| **שדרוג PHP מ-8.2 ל-8.3** | דרישת התקן. `wp shevach preflight` נכשל על פחות מ-8.3 | שורה `PHP 8.3+` ב-preflight |
| **Redis object cache** | בלי Redis עמוד הבית מריץ כ-100 שאילתות. עם Redis: 1–2. נבדק מקומית עם Redis Object Cache, וכל הבדיקות עברו | שורה `Persistent object cache` ב-preflight |
| **IP אמיתי של המבקר מאחורי Cloudflare** | הגבלת הקצב של טופס יצירת הקשר מזהה מבקר לפי IP. בלי ההגדרה כל המבקרים נראים כמו כמה כתובות של Cloudflare | ב-LiteSpeed Cache: ‏General › Use client IP in header: `CF-Connecting-IP`, ולהגביל לטווחי ה-IP של Cloudflare. ב-nginx: ‏`real_ip_header CF-Connecting-IP` + `set_real_ip_from` לטווחים של Cloudflare |
| גיבוי אוטומטי יומי + snapshot ידני ביום העלייה | נקודת חזרה | בלוח הבקרה של FlyWP |

### Cloudflare

- **לא לשמור ב-cache עמודים אישיים.** אסור ש-Cache Everything או Edge TTL ידרסו את `no-cache` בעמודים: עגלה, תשלום, החשבון שלי, רשימת משאלות (`/cart/`, `/checkout/`, `/my-account/`, `/wishlist/` והכתובות העבריות שלהם). התבנית שולחת `Cache-Control: no-cache, no-store` וגם `noindex` בעמודים האלה. כלל cache של Cloudflare צריך לכבד את זה, או לעקוף את הנתיבים במפורש.
- **הגבלת קצב לחיפוש:** Security › WAF › Rate limiting rules. נתיב `/wp-json/shevach/v1/search` (וגם `/he/wp-json/shevach/v1/search`), למשל 60 בקשות לדקה ל-IP, פעולה Block לדקה. החיפוש עצמו כבר מוגבל ל-4 מילים ושמור ב-cache.
- **Purge** אחרי העלייה (ראו שלב 3).
- **אם Cloudflare שומר HTML** (‏Cache Everything או APO): התבנית מבקשת ניקוי רק מ-LiteSpeed. שינוי מחירי משלוח, מבצעים או הפניה יופיע ב-Cloudflare רק כשתוקף ה-cache פג, או אחרי Purge ידני. אם Cloudflare לא שומר HTML (ברירת המחדל), אין בעיה.
- **ביטול הפניה של עמוד ישן** (מחיקת השדה `_shevach_redirect_to`): לנקות את ה-cache של העמוד הישן ב-LiteSpeed וב-Cloudflare. דפדפנים שומרים 301 לזמן רב, ולכן כדאי לבטל הפניה רק כשבאמת צריך.

### LiteSpeed Cache

- להשאיר את ה-cache הרגיל של עמודים ציבוריים. העמודים הציבוריים של התבנית לא שולחים cookies, כך שהם נשמרים ב-cache כמו שצריך.
- **לכבות** את Combine/Minify ל-CSS ול-JS, ואת "Load JS Deferred". התבנית כבר שולחת קבצים מוקטנים ו-`defer`, וכפל אופטימיזציה רק שובר.
- **להשאיר** את המרת התמונות ל-WebP (Image Optimization). בסביבה המקומית רוב התמונות הן PNG/JPG, ובאתר החי הן יוגשו כ-WebP.
- Guest Mode ו-UCSS: כבוי.

### החלטות של הלקוח לפני יום העלייה

- [ ] **העברית ציבורית או סגורה?** ‏`he_public` (הגדרות › שבח). ברירת המחדל: סגורה, ורק מנהלים רואים את `/he/`. כדי לשמור על מבנה הקישורים של היום, העברית צריכה להיפתח ביום העלייה. אחרת כתובות `/he/...` מפנות זמנית לאנגלית.
- [ ] שם רכז/ת הנגישות ותאריך עדכון ההצהרה (הגדרות › שבח).
- [ ] רשימת התוספים שנשארים פעילים (PayPlus, Iconic, CFE, Discount Rules וכו'). נבדקת ב-staging, ראו שלב 2.
- [ ] תוכן חסר: מדיניות החזרות. ‏`/store-locations/` (חנויות דמו) מפנה לצרו קשר (אושר).
- [ ] **עמוד המבצעים:** מציג אוטומטית מוצרים עם מחיר מבצע ומוצרים בקטגוריה "Sale". לאשר עם הלקוח שזו הדרך שבה הוא מסמן מבצעים, ואם ההנחה עצמה ניתנת ב-Discount Rules (ראו `docs/phase10/README.md`).
- [ ] **עמוד המשלוחים:** לאשר את רשימת השכונות (הגדרות › שבח) ואת ארבעת השלבים, למלא "כותרת (עברית)" לכל שיטת משלוח (WooCommerce › הגדרות › משלוח), ולבדוק שההפניה 301 מ-`/search-adress/` ל-`/delivery/` עובדת (הוחלט; ראו `docs/phase11/README.md`).

---

## 2. חזרה גנרלית על staging

**מטרה:** להריץ בדיוק את שלב 3 על עותק טרי של האתר החי, למדוד כמה זמן כל צעד לוקח ולתקן כל הפתעה, לפני שהאתר החי במצב תחזוקה.

1. לשכפל את האתר החי ל-staging, מסד נתונים וקבצים. ב-staging: ‏`WP_ENVIRONMENT_TYPE` = `staging`, חסימת מנועי חיפוש, וכיבוי שליחת מיילים ללקוחות (תוסף SMTP במצב בדיקה, או Mailpit של FlyWP).
2. להריץ את כל שלב 3 עם שעון, כולל `migrate`, `verify` ו-`cleanup`.
3. לבדוק ב-staging:
   - [ ] כל התוספים שנשארים פעילים עובדים עם התבנית: תשלום PayPlus (עסקת בדיקה), שעות משלוח של Iconic, שדות CFE בתשלום, Discount Rules בעגלה.
   - [ ] מיילים של הזמנה (לקוח ומנהל), בעברית ובאנגלית: הזמנה מהאתר העברי מקבלת מיילים בעברית (גם כשהסטטוס משתנה מהניהול), והמייל לחנות נשאר באנגלית. ראו `docs/phase9/README.md`.
   - [ ] הזמנה ישנה מתקופת WPML שנעשתה בעברית: שינוי סטטוס בניהול שולח ללקוח מייל בעברית.
   - [ ] `wp shevach wpml status`: רשימת הפריטים שקיימים רק בעברית, והחלטה מה למחוק ידנית (ראו `docs/phase7/README.md`).
   - [ ] `wp shevach wpml verify --save-urls=he-urls.csv`: כל כתובת עברית זהה לכתובת של WPML. לבדוק בדפדפן מדגם מהקובץ.
   - [ ] `wp shevach preflight`: בלי FAIL.
   - [ ] Lighthouse על staging מאחורי LiteSpeed ו-Cloudflare: עמוד הבית, קטגוריה, מוצר, עגלה, במובייל ובמחשב.
   - [ ] הזמנה מלאה מקצה לקצה, באנגלית ובעברית.
4. לרשום כמה זמן לקח כל צעד. מזה נגזר חלון התחזוקה (צפי: 30–60 דקות).

---

## 3. יום העלייה

בשעה עם מעט הזמנות. שני אנשים: אחד מריץ, אחד בודק.

### 3.1 לפני מצב תחזוקה

להעלות את התבנית בלי להפעיל. זה **קובץ אחד**: התוסף Shevach Core נמצא בתוכו (`bundled/shevach-core`), והתבנית מתקינה ומפעילה אותו בעצמה כשמפעילים אותה (סעיף 3.4):

```bash
wp theme install shevach-theme-1.0.0.zip
```

אפשר גם דרך הממשק: תצוגה › ערכות עיצוב › הוספה › העלאת ערכת עיצוב, **בלי** ללחוץ "הפעלה".

להעתיק לשרת את `tools/content/` (עבור `apply-pages`).

### 3.2 מצב תחזוקה

מצב התחזוקה חייב לאפשר **למנהלים מחוברים** לראות את האתר, כדי לבדוק אותו לפני הפתיחה. האפשרות המובנית של WooCommerce, Coming soon ‏(הגדרות › Site visibility), עושה בדיוק את זה:

```bash
wp option update woocommerce_coming_soon yes
```

```bash
wp option update woocommerce_store_pages_only no
```

לבדוק בחלון גלישה פרטי שהאתר באמת סגור. **מהרגע הזה אין הזמנות חדשות**, ולכן חזרה לגיבוי לא תאבד הזמנות.

נבדק מקומית עם התבנית החדשה:

- מבקר רואה עמוד כללי של "coming soon" (באנגלית), בכל כתובת.
- מנהל מחובר רואה את כל האתר.
- העמוד חוזר עם סטטוס 200 ו-`Cache-Control: max-age=60`. לכן חובה לנקות את ה-cache של LiteSpeed ו-Cloudflare **אחרי** הפתיחה (סעיף 4), אחרת מבקרים עלולים לראות את עמוד ה-coming soon עוד כמה דקות.
- כדאי לא להשאיר את האתר במצב הזה יותר מכמה שעות: מנועי חיפוש מקבלים 200 על עמוד ריק.

### 3.3 גיבוי

```bash
wp db export before-launch-$(date +%F-%H%M).sql
```

ועוד snapshot בלוח הבקרה של FlyWP. להוריד את קובץ ה-SQL למחשב, לבדוק שהוא לא ריק, ולמחוק אותו מהשרת.

### 3.4 כיבוי התוספים שהוחלפו והפעלת התבנית

התוספים שהתבנית והתוסף מחליפים (רשימה מלאה ב-`wp shevach preflight`, שורה "Replaced plugins are off"):

| תוסף | הוחלף ב- |
|---|---|
| WPML, ‏WPML String Translation, ‏WPML Media, ‏WooCommerce Multilingual | מנוע השפות של Shevach Core |
| Elementor, ‏Elementor Pro | תבניות התבנית |
| Woodmart core, ‏WPBakery | התבנית |
| UserWay | תבנית נגישה + הצהרת נגישות |

```bash
wp plugin deactivate sitepress-multilingual-cms wpml-string-translation woocommerce-multilingual
```

```bash
wp plugin deactivate elementor elementor-pro woodmart-core
```

השמות המדויקים מתוך `wp plugin list --status=active` (נבדק בחזרה על staging). **לא למחוק אותם** בשלב הזה.

```bash
wp theme activate shevach-theme
```

```bash
wp shevach-theme core
```

הפקודה השנייה מתקינה ומפעילה את Shevach Core מתוך התבנית, ומדפיסה `Success: Shevach Core 1.0.0 is installed and active.` (ההפעלה עצמה כבר עושה את זה בטעינה הבאה; הפקודה מוודאת). לבדוק עם `wp plugin list --name=shevach-core`: ‏active, 1.0.0. אם יש `DISALLOW_FILE_MODS` או שאין הרשאת כתיבה לתיקיית התוספים, הפקודה נכשלת עם הסבר. אז מתקינים את `shevach-core-1.0.0.zip` (נבנה לצד התבנית ב-`dist/`) עם `wp plugin install … --activate`.

עדכון עתידי: מעלים גרסה חדשה של התבנית, והיא מעדכנת את התוסף בעצמה בכניסה הבאה של מנהל או בהרצת WP-CLI. היא לא מורידה גרסה.

### 3.5 העברת התוכן מ-WPML

```bash
wp shevach wpml status
```

```bash
wp shevach wpml migrate --orders
```

```bash
wp eval-file tools/content/apply-pages.php allow-production
```

```bash
wp shevach wpml verify --save-urls=he-urls.csv
```

```bash
wp shevach wpml cleanup --dry-run
```

```bash
wp shevach wpml cleanup --yes --allow-production
```

```bash
wp shevach wpml verify && wp rewrite flush
```

- `cleanup` כותב גיבוי JSON של כל מה שהוסר (`wp-content/shevach-wpml-backup-…json`, הרשאות 600). **להוריד אותו ולמחוק מהשרת.**
- אם `verify` מדווח על כתובת שהשתנתה: לעצור ולבדוק לפני `cleanup`.

### 3.6 הגדרות

- **הגדרות › שבח:** טלפון, מייל, כתובות, שעות, רכז/ת נגישות. אפשר להעביר מ-staging:

  ```bash
  wp option get shevach_core_settings --format=json > settings.json
  ```

  ```bash
  wp option update shevach_core_settings --format=json < settings.json
  ```

- **מראה › עמוד הבית** (האופציה `shevach_home`): אותו דבר. תמונות שהועלו רק ל-staging צריך להעלות קודם לאתר החי, ולעדכן את המזהים שלהן.
- **תפריטים:** לשייך תפריט לכל מיקום, באנגלית ובעברית (`top`/`top_he`, `categories`/`categories_he`, `footer`/`footer_he`). `migrate` משייך אוטומטית תפריטים שהיו מתורגמים ב-WPML.
- **תרגום WooCommerce ווורדפרס לעברית:** בלעדיו הטקסטים של WooCommerce (עגלה, קופה, מיילים) נשארים באנגלית ב-`/he/`. ‏preflight מתריע על זה. אם הוא כבר מותקן מתקופת WPML, אפשר לדלג.

  ```bash
  wp language core install he_IL && wp language plugin install woocommerce he_IL
  ```

- **עמוד תנאים (WooCommerce › הגדרות › מתקדם):** ‏preflight מתריע כשאין. כשיגיע הטקסט של מדיניות ההחזרים והביטול, לבחור אותו כאן, כדי שבקופה תופיע תיבת "קראתי ואני מסכים/ה".
- **עברית:** לפתוח לפי החלטת הלקוח:

  ```bash
  wp option patch update shevach_core_settings he_public true --format=json
  ```

### 3.7 ניקוי cache ובדיקה אוטומטית

```bash
wp cache flush && wp litespeed-purge all
```

ב-Cloudflare: ‏Caching › Purge Everything.

```bash
wp shevach preflight
```

אסור FAIL. כל WARN צריך להיות מוסבר (למשל Yoast לא פעיל, אם הוחלט כך).

---

## 4. בדיקות go / no-go (עדיין במצב תחזוקה, כמנהל)

| בדיקה | אנגלית | עברית |
|---|---|---|
| דף הבית: באנרים, קרוסלות, תפריטים, פוטר | ☐ | ☐ |
| חנות, קטגוריה ותת-קטגוריה: מוצרים, סינון, מיון, עמוד 2 | ☐ | ☐ |
| מוצר פשוט ומוצר עם וריאציות: מחיר, גלריה, הוספה לסל | ☐ | ☐ |
| עגלת צד ועגלה: שינוי כמות, קופון, Discount Rules | ☐ | ☐ |
| תשלום: שדות CFE, שעות משלוח (Iconic), PayPlus | ☐ | ☐ |
| החשבון שלי: התחברות, הזמנות קודמות | ☐ | ☐ |
| חיפוש חי | ☐ | ☐ |
| יצירת קשר: שליחה ומייל שמגיע | ☐ | ☐ |
| הצהרת נגישות, מדיניות פרטיות, 404 | ☐ | ☐ |
| מדגם של 20 כתובות מ-`he-urls.csv`: נפתחות בלי הפניה (חוץ מעמודים שהוחלפו ומפנים, ראו `docs/phase12/README.md`) | — | ☐ |
| מתג השפה בכל סוג עמוד מוביל לאותו עמוד בשפה השנייה | ☐ | ☐ |
| הזמנה במערכת הניהול מלפני העלייה: פריטים, מחירים ומוצרים מקושרים | ☐ | — |
| מסך ההזמנה מציג "Customer language", והמייל ללקוח בשפת ההזמנה | ☐ | ☐ |
| עמוד המבצעים (`/promotions/`, ‏`/he/מבצעים/`): המוצרים של קטגוריית Sale ומוצרים במחיר מבצע, מיון, עמוד 2 | ☐ | ☐ |
| עמוד המשלוחים (`/delivery/`, ‏`/he/מְסִירָה/`): חיפוש שכונה, המחירים תואמים את הקופה, שם שיטת המשלוח בעברית בקופה העברית | ☐ | ☐ |
| הפניות 301, באנגלית ובעברית: `/search-adress/` למשלוחים, `/store-locations/` לצרו קשר, `/ch2/` לעגלה, `/menu/` ו-`/all-products/` לחנות, `/home/`, ‏`/404-2/` ו-`/ideas-for-breakfest/` לדף הבית. ב-sitemap של Yoast הן כבר לא מופיעות | ☐ | ☐ |

**הזמנת בדיקה אמיתית:** הלקוח מבצע הזמנה קטנה ב-PayPlus ומבטל או מזכה אותה. ההזמנה עוברת גם כשהאתר במצב Coming soon, כי מנהל מחובר רואה את האתר.

### No-go: חזרה אחורה

אם משהו מהותי לא עובד ואין תיקון מהיר:

```bash
wp db import before-launch-YYYY-MM-DD-HHMM.sql
```

```bash
wp cache flush && wp litespeed-purge all
```

ב-Cloudflare: ‏Purge Everything.

השחזור מחזיר גם את התבנית הישנה, את התוספים הפעילים ואת WPML, כי כולם שמורים במסד הנתונים. כיוון שהאתר היה סגור, לא אבדו הזמנות. **אחרי שהאתר נפתח כבר לא משחזרים גיבוי**, אלא מתקנים קדימה. שחזור היה מוחק הזמנות.

### Go: פתיחה

```bash
wp option update woocommerce_coming_soon no
```

```bash
wp litespeed-purge all
```

ב-Cloudflare: ‏Purge Everything. לבדוק בחלון פרטי, באנגלית ובעברית.

---

## 5. אחרי העלייה

**ביום הראשון:**

- [ ] `wp-content/debug.log` (אם הלוג פעיל): שום שגיאה מ-`shevach-theme` או `shevach-core`.
- [ ] הזמנות נכנסות ומיילים יוצאים.
- [ ] PageSpeed Insights על עמוד הבית, קטגוריה ומוצר, במובייל ובמחשב. זו המדידה האמיתית, מאחורי LiteSpeed ו-Cloudflare.
- [ ] לוודא שגיבויי ה-JSON וה-SQL נמחקו מהשרת.

**בשבוע הראשון:**

- [ ] Google Search Console: שגיאות 404 וכתובות שלא נסרקו, במיוחד תחת `/he/`.
- [ ] Core Web Vitals (CrUX) מתחילים להתעדכן אחרי כ-28 יום.
- [ ] תלונות של לקוחות על כתובות ישנות. כתובת עברית שהשתנתה מקבלת הפניה 301 (נבדק ב-`verify`).

**אחרי שבועיים יציבים:**

- [ ] למחוק את התוספים שכובו (WPML, Elementor, Woodmart וכו'). עד אז הם נשארים מותקנים וכבויים, למקרה שצריך לבדוק משהו.
- [ ] לשקול מחיקה של טבלאות WPML (`icl_*`). הן לא מזיקות, אז אין דחיפות.
- [ ] סריקת אבטחה חוזרת (`tools/audit/static.sh`) וסקירה של התוספים שנשארו.
