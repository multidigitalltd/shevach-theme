<?php
/**
 * The live site's business details (contact page, footer, accessibility statement, delivery
 * page), captured from its public pages. Only empty settings are filled.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

return array(
	'phone'          => '02-5811286',
	'mobile'         => '055-6894771',
	'email'          => 'shevachfruitstore358@gmail.com',
	'address_en'     => '5 Ma’avor HaMitla St., Jerusalem',
	'address_he'     => 'מעבר המיתלה 5, ירושלים',
	'map_url'        => 'https://waze.com/ul?q=5%20Ma%E2%80%99avor%20HaMitla%20St.,%20Jerusalem&z=10&navigate=yes',
	'whatsapp'       => '972556894771',
	'hours_en'       => "Sunday–Thursday: 8:00–20:00\nFriday: 8:00–14:00",
	'hours_he'       => "ראשון–חמישי: 08:00–20:00\nשישי: 08:00–14:00",
	// From the live accessibility statement (26.05.2025).
	'a11y_store_en'  => "Accessible entrance – yes\nAccessible door – yes\nParking nearby – yes\nDisabled parking – yes\nAccessible service counter – yes\nAccessible toilets – no\nHearing loop – no",
	'a11y_store_he'  => "כניסה נגישה – כן\nדלת נגישה – כן\nחניה בקרבת מקום – כן\nחניית נכים – כן\nעמדת שירות נגישה – כן\nשירותי נכים – לא\nלולאת השראה – לא",
	// The live site's delivery-area list (its /search-adress/ page).
	'delivery_areas' => "רמת אשכול - Ramat Eshkol\nסורצקין - Sorotzkin\nרוממה - Romema\nשערי חסד - Sha'arei Chesed\nרובע - Harova\nטלביה - Talbiyeh\nבקעה - Baka\nרחביה - Rehavia\nהגבעה הצרפתית - Givat HaTzarfatit\nרמת שלמה - Ramat Shlomo\nרמות - Ramot\nבית וגן - Bayit Vegan\nהר נוף - Har Nof\nגבעת שאול - Givat Shaul\nארמון הנציב - Armon Hanatziv\nתלפיות - Talpiot",
);
