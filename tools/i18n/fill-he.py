"""Create/refresh he_IL .po files from the .pot templates using the dictionary below.

Usage: python3 tools/i18n/fill-he.py   (then: wp i18n make-mo / make-php, see docs/dev-setup.md)
Strings missing here stay untranslated (English) in the .po.
"""
import re
from pathlib import Path

HE = {
    # Phase 5: cart / checkout / account.
    "Your cart is currently empty.": "סל הקניות ריק כרגע.",
    "Before you proceed to checkout, add some products to your cart. You will find plenty of fresh products in our shop.": "לפני המעבר לתשלום יש להוסיף מוצרים לסל. בחנות יש מגוון גדול של מוצרים טריים.",
    # Phase 4: side cart, wishlist, labels, WhatsApp.
    "Your cart is empty.": "סל הקניות ריק.",
    "Loading your cart…": "טוען את סל הקניות…",
    "Something went wrong. Please try again.": "משהו השתבש. נא לנסות שוב.",
    "%s was added to your cart.": "המוצר %s נוסף לסל.",
    "%s was removed from your cart.": "המוצר %s הוסר מהסל.",
    "Cart updated.": "הסל עודכן.",
    "Remove %s": "הסרת %s",
    "Quantity of %s": "כמות של %s",
    "One less %s": "הפחתת יחידה של %s",
    "One more %s": "הוספת יחידה של %s",
    "Shopping cart": "סל קניות",
    "Close cart": "סגירת הסל",
    "Subtotal:": "סכום ביניים:",
    "View cart": "לצפייה בסל",
    "Checkout": "לתשלום",
    "Return to shop": "חזרה לחנות",
    "Your wishlist is empty. Tap the heart on a product to save it here.": "רשימת המשאלות ריקה. לחיצה על הלב שליד מוצר תשמור אותו כאן.",
    "Add %s to wishlist": "הוספת %s לרשימת המשאלות",
    "Add to wishlist": "הוספה לרשימת המשאלות",
    "%s was added to your wishlist.": "המוצר %s נוסף לרשימת המשאלות.",
    "%s was removed from your wishlist.": "המוצר %s הוסר מרשימת המשאלות.",
    "Hi *Shevach*! I need more info about Shevach {url}": "היי *שבח*! אשמח לקבל מידע נוסף {url}",
    "Chat on WhatsApp (opens in a new tab)": "שיחה בוואטסאפ (נפתח בכרטיסייה חדשה)",
    "Green": "ירוק",
    "Orange": "כתום",
    "Dark": "כהה",
    "Product label (English)": "תווית מוצר (אנגלית)",
    "Product label (Hebrew)": "תווית מוצר (עברית)",
    "Label colour": "צבע התווית",
    "Wishlist page": "עמוד רשימת המשאלות",
    "Store features": "תכונות החנות",
    "Previous page": "העמוד הקודם",
    "Next page": "העמוד הבא",
    "Breadcrumb": "פירורי לחם",
    "Description": "תיאור",
    "Clear options": "ניקוי הבחירה",
    "Clear": "ניקוי",
    "Please choose an option before adding this product to your cart.": "יש לבחור אפשרות לפני הוספת המוצר לסל.",
    "Sorry, this option is unavailable. Please choose another one.": "מצטערים, האפשרות הזו אינה זמינה. נא לבחור אפשרות אחרת.",
    "Sorry, no product matches your choice. Please choose another option.": "מצטערים, אין מוצר שמתאים לבחירה. נא לבחור אפשרות אחרת.",
    "Product options cleared.": "הבחירה נוקתה.",
    "%d products found. Use the arrow keys to browse.": "נמצאו %d מוצרים. אפשר לעבור ביניהם עם מקשי החיצים.",
    "No products found": "לא נמצאו מוצרים",
    "Show all results": "לכל התוצאות",
    "Sort products": "מיון מוצרים",
    "Sort": "מיון",
    "Sale": "מבצע",
    "Show image %1$d of %2$d": "הצגת תמונה %1$d מתוך %2$d",
    "More products you might like": "מוצרים נוספים שאולי תאהבו",
    "You may also like": "אולי יעניין אותך גם",
    "%1$d of %2$d": "%1$d מתוך %2$d",
    "(opens in a new tab)": "(נפתח בכרטיסייה חדשה)",
    "(opens navigation in a new tab)": "(פותח ניווט בכרטיסייה חדשה)",
    "Add to cart": "הוספה לסל",
    "All Categories": "כל הקטגוריות",
    "All Products": "כל המוצרים",
    "All categories": "כל הקטגוריות",
    "Back to home": "חזרה לדף הבית",
    "Cart": "סל קניות",
    "Categories": "קטגוריות",
    "Close menu": "סגירת התפריט",
    "Contact Us": "צרו קשר",
    "Email": "אימייל",
    "Featured": "מומלצים",
    "I agree to be contacted about my request": "אני מסכים/ה שיחזרו אליי בנוגע לפנייה",
    "I have read and agree to the %s": "קראתי ואני מסכים/ה ל%s",
    "Information": "מידע",
    "Language": "שפה",
    "Let’s stay in touch": "דברו איתנו",
    "Menu": "תפריט",
    "Name": "שם",
    "New contact request – %s": "פנייה חדשה מהאתר – %s",
    "Next videos": "הסרטונים הבאים",
    "Nothing found.": "לא נמצאו תוצאות.",
    "Open menu": "פתיחת התפריט",
    "Page not found": "העמוד לא נמצא",
    "Pause scrolling": "עצירת הגלילה",
    "Phone": "טלפון",
    "Play scrolling": "הפעלת הגלילה",
    "Play video: %s": "הפעלת סרטון: %s",
    "Please enter your name, an email or phone number, and accept the privacy policy.": "נא למלא שם, אימייל או טלפון, ולאשר את מדיניות הפרטיות.",
    "Popular Categories": "קטגוריות פופולריות",
    "Previous videos": "הסרטונים הקודמים",
    "Privacy Policy": "מדיניות הפרטיות",
    "Read more": "לפרטים",
    "Search": "חיפוש",
    "Search products": "חיפוש מוצרים",
    "Search results for: %s": "תוצאות חיפוש עבור: %s",
    "Select options": "בחירת אפשרויות",
    "Send": "שליחה",
    "Sending…": "שולח…",
    "Shop by category": "קנייה לפי קטגוריה",
    "Show slide %d": "הצגת שקופית %d",
    "Show subcategories of %s": "הצגת תתי־קטגוריות של %s",
    "Skip to content": "דילוג לתוכן",
    "Sold out": "אזל מהמלאי",
    "Something went wrong. Please call us or try again later.": "משהו השתבש. נא להתקשר אלינו או לנסות שוב מאוחר יותר.",
    "Thank you! We will get back to you soon.": "תודה! נחזור אליכם בהקדם.",
    "The form expired. Please send it again.": "תוקף הטופס פג. נא לשלוח שוב.",
    "The page you were looking for does not exist.": "העמוד שחיפשתם לא קיים.",
    "Too many requests. Please try again in a few minutes or call us.": "יותר מדי פניות. נא לנסות שוב בעוד כמה דקות או להתקשר אלינו.",
    "UX/UI & development by Multi Digital": "עיצוב ופיתוח: מולטי דיגיטל",
    "Video %d": "סרטון %d",
    "Videos": "סרטונים",
    "Why shop with us": "למה לקנות אצלנו",
    "Wishlist": "רשימת משאלות",
    "in %s": "ב%s",
    "slide": "שקופית",
}

def esc(s):
    return s.replace("\\", "\\\\").replace('"', '\\"')

root = Path(__file__).resolve().parents[2]
for pot in [root / "theme/shevach-theme/languages/shevach-theme.pot", root / "plugin/shevach-core/languages/shevach-core.pot"]:
    text = pot.read_text(encoding="utf-8")
    header, _, body = text.partition('\n\n')
    header = header.replace('"Language: \\n"', '"Language: he_IL\\n"')
    if '"Language: he_IL' not in header:
        header = header.replace('"Content-Type:', '"Language: he_IL\\n"\n"Plural-Forms: nplurals=2; plural=(n != 1);\\n"\n"Content-Type:', 1)
    out = []
    for block in body.split('\n\n'):
        m = re.search(r'^msgid "(.*)"$', block, re.M)
        if m:
            src = m.group(1).replace('\\"', '"')
            if src in HE:
                block = re.sub(r'^msgstr ""$', 'msgstr "' + esc(HE[src]) + '"', block, flags=re.M)
        out.append(block)
    # Themes load "{locale}.mo" from their languages folder; plugins load "{domain}-{locale}.mo".
    po = pot.with_name("he_IL.po" if "theme" in pot.stem else pot.stem + "-he_IL.po")
    po.write_text(header + '\n\n' + '\n\n'.join(out), encoding="utf-8")
    print(po.relative_to(root), sum(1 for b in out if re.search(r'^msgstr "[^"]', b, re.M)), "translated")
