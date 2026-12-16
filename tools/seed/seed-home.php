<?php
/**
 * Seed the LOCAL dev site with the live homepage content, header/footer data and menus.
 *
 * Images must already be in wp-content/uploads at their live paths (see docs/dev-setup.md).
 * Usage: wp eval-file tools/seed/seed-home.php --allow-root
 *
 * @package Shevach\Tools
 */

// phpcs:disable -- Dev-only CLI script.

if ( ! defined( 'WP_CLI' ) || 'local' !== wp_get_environment_type() ) {
	exit( "Local environment only.\n" );
}

require_once ABSPATH . 'wp-admin/includes/image.php';

/** Register an uploads file as an attachment (idempotent). */
$att = static function ( string $rel ): int {
	$uploads = wp_get_upload_dir();
	$file    = $uploads['basedir'] . '/' . $rel;
	if ( ! file_exists( $file ) ) {
		WP_CLI::warning( "missing $rel" );
		return 0;
	}
	$found = get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'meta_key'    => '_wp_attached_file',
			'meta_value'  => $rel,
			'fields'      => 'ids',
			'numberposts' => 1,
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}
	$type = wp_check_filetype( $file, array_merge( get_allowed_mime_types(), array( 'svg' => 'image/svg+xml' ) ) );
	$id   = wp_insert_attachment(
		array(
			'post_mime_type' => $type['type'],
			'post_title'     => pathinfo( $file, PATHINFO_FILENAME ),
			'post_status'    => 'inherit',
		),
		$file
	);
	if ( 'image/svg+xml' !== $type['type'] ) {
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	}
	return (int) $id;
};
$term = static fn( string $path ): int => (int) ( get_term_by( 'slug', basename( $path ), 'product_cat' )->term_id ?? 0 );

// --- Business details (plugin settings) -----------------------------------------
$settings = (array) get_option( 'shevach_core_settings', array() );
update_option(
	'shevach_core_settings',
	array_merge(
		$settings,
		array(
			'phone'      => '02-5811286',
			'email'      => 'shevachfruitstore358@gmail.com',
			'address_en' => '5 Ma’avor HaMitla St., Jerusalem',
			'address_he' => 'מעבר המיתלה 5, ירושלים',
			'map_url'    => 'https://waze.com/ul?q=5%20Ma%E2%80%99avor%20HaMitla%20St.,%20Jerusalem&z=10&navigate=yes',
			'whatsapp'   => '972556894771',
		)
	)
);
$privacy = get_page_by_path( 'privacy-policy' );
if ( $privacy ) {
	wp_update_post( array( 'ID' => $privacy->ID, 'post_status' => 'publish' ) );
	update_option( 'wp_page_for_privacy_policy', $privacy->ID );
}
update_option( 'woocommerce_price_num_decimals', 2 );

// --- Logo ------------------------------------------------------------------------
set_theme_mod( 'custom_logo', $att( '2024/11/Asset-3-1.svg' ) );

// --- Rail icons + category order (live order) -------------------------------------
$rail = array(
	'fruit'                => '2026/11/icon-fruit.svg',
	'vegetables'           => '2026/11/icon-vegetables.svg',
	'shabbos'              => '2026/11/icon-shabbos.svg',
	'platters'             => '2026/11/icon-platters.svg',
	'baking-pantry-basics' => '2026/11/icon-pantry.svg',
	'dairy-eggs'           => '2026/11/icon-dairy.svg',
	'deli-meat'            => '2026/11/icon-deli.svg',
	'acai-sushi-salads'    => '2026/11/icon-acai.svg',
	'freezer'              => '2026/12/icon-freezer.svg',
);
$order = 0;
foreach ( $rail as $slug => $icon ) {
	$id = $term( $slug );
	if ( $id ) {
		update_term_meta( $id, '_shevach_rail_icon', $att( $icon ) );
		update_term_meta( $id, 'order', ++$order );
	}
}
$he_names = array( 'sale' => 'מבצעים' );
foreach ( array( 'sale', 'uncategorized' ) as $slug ) {
	if ( $id = $term( $slug ) ) {
		update_term_meta( $id, 'order', ++$order );
	}
}

// --- Menus ---------------------------------------------------------------------
$menu = static function ( string $name, array $pages ): int {
	$existing = wp_get_nav_menu_object( $name );
	if ( $existing ) {
		wp_delete_nav_menu( $existing->term_id );
	}
	$id = wp_create_nav_menu( $name );
	foreach ( $pages as $slug => $title ) {
		$page = get_page_by_path( $slug );
		if ( $page ) {
			wp_update_nav_menu_item(
				$id,
				0,
				array(
					'menu-item-object-id' => $page->ID,
					'menu-item-object'    => 'page',
					'menu-item-type'      => 'post_type',
					'menu-item-title'     => $title,
					'menu-item-status'    => 'publish',
				)
			);
		}
	}
	return $id;
};
$locations           = (array) get_theme_mod( 'nav_menu_locations', array() );
$locations['top']    = $menu( 'Top EN', array( 'about-us' => 'About Us', 'contact-us' => 'Contact Us' ) );
$locations['top_he'] = $menu( 'Top HE', array( 'about-us' => 'אודות', 'delivery' => 'משלוחים', 'contact-us' => 'צרו קשר' ) );
set_theme_mod( 'nav_menu_locations', $locations );

// --- Homepage ------------------------------------------------------------------
$banner = static fn( array $a ) => array_merge(
	array( 'title_en' => '', 'title_he' => '', 'text_en' => '', 'text_he' => '', 'button_en' => '', 'button_he' => '', 'term' => 0, 'url' => '', 'image' => 0, 'bg' => '', 'color' => '' ),
	$a
);
$fruit_platters = $term( 'fruit-platters' );
$veg_platters   = $term( 'vegetable-platters' );

$home = array(
	'general'    => array(
		'heading_icon' => $att( '2026/01/Group-470668.png' ),
		'footer_image' => $att( '2026/02/ChatGPT_Image_Jul_6__2025__02_21_35_PM-removebg-preview1-1.png' ),
	),
	'hero'       => array(
		'items' => array(
			$banner( array(
				'title_en'  => 'Fruit Platters',
				'title_he'  => 'מגשי פירות',
				'text_en'   => 'Fresh, beautiful fruit — perfect for Shabbos, Yom Tov, simchos & parties.',
				'text_he'   => 'פירות טריים ומרהיבים – מושלמים לשבתות, לחגים, לשמחות ולאירועים.',
				'button_en' => 'Shop Fruit Platters>>',
				'button_he' => 'למגשי הפירות >>',
				'term'      => $fruit_platters,
				'image'     => $att( '2026/02/Fruit-platter-removebg-preview.webp' ),
				'bg'        => 'rgba(140,197,64,.52)',
			) ),
			$banner( array(
				'title_en'  => 'Fruit Platters',
				'title_he'  => 'מגשי פירות',
				'text_en'   => 'Fresh, beautiful fruit — perfect for Shabbos, Yom Tov, simchos & parties.',
				'text_he'   => 'פירות טריים ומרהיבים – מושלמים לשבתות, לחגים, לשמחות ולאירועים.',
				'button_en' => 'Shop Fruit Platters>>',
				'button_he' => 'למגשי הפירות >>',
				'term'      => $fruit_platters,
				'image'     => $att( '2026/01/Gemini_Generated_Image_ljd8rcljd8rcljd8-removebg-preview-1.webp' ),
				'bg'        => 'rgba(255,218,118,.53)',
			) ),
		),
	),
	'promos'     => array(
		'items' => array(
			$banner( array(
				'title_en'  => 'Fruit Platters',
				'title_he'  => 'מגשי פירות',
				'text_en'   => 'Fresh, beautiful fruit for Shabbos, Yom Tov & simchos',
				'text_he'   => 'פירות טריים ומרהיבים לשבת, לחג ולשמחות',
				'button_en' => 'Shop Fruit Platters >>',
				'button_he' => 'למגשי הפירות >>',
				'term'      => $fruit_platters,
				'image'     => $att( '2026/02/Fruit-platter-removebg-preview.webp' ),
				'bg'        => '#ffda76',
			) ),
			$banner( array(
				'title_en'  => 'Vegetable Platters',
				'title_he'  => 'מגשי ירקות',
				'text_en'   => 'Fresh, colorful vegetables – cut and ready to serve',
				'text_he'   => 'ירקות טריים וצבעוניים – חתוכים ומוכנים להגשה',
				'button_en' => 'Shop Vegetable Platters >>',
				'button_he' => 'למגשי הירקות >>',
				'term'      => $veg_platters,
				'image'     => $att( '2026/11/veg-platter-cutout.png' ),
				'bg'        => '#cc3f17', // Live #f05023 fails AA with white text (3.6:1); #cc3f17 = 4.9:1.
				'color'     => '#ffffff',
			) ),
		),
	),
	'marquee'    => array(
		'items' => array(
			array( 'text_en' => 'Fast delivery across the Jerusalem area', 'text_he' => 'משלוחים מהירים בכל אזור ירושלים', 'icon' => $att( '2026/01/Group-470541.svg' ) ),
			array( 'text_en' => 'Fresh products every day', 'text_he' => 'סחורה טרייה בכל יום', 'icon' => $att( '2026/01/Group-470540.svg' ) ),
			array( 'text_en' => '24/6 support — always here for you', 'text_he' => 'שירות 24/6 — תמיד כאן בשבילכם', 'icon' => $att( '2026/01/Group-470542.svg' ) ),
		),
	),
	'popular'    => array(
		'title_en' => 'Popular Categories',
		'title_he' => 'קטגוריות פופולריות',
		'items'    => array(
			array(
				'term'  => $term( 'fruit' ),
				'image' => $att( '2026/01/Group-470665-1.png' ),
				'bg'    => '#ffeab5',
				'link1' => $term( 'fresh-fruit-fruit' ),
				'link2' => $term( 'fresh-fruit' ),
				'link3' => $term( 'fresh-fruits-and-nuts' ),
				'link4' => $term( 'frozen-fruit' ),
			),
			array(
				'term'  => $term( 'vegetables' ),
				'image' => $att( '2026/01/Group-470689.png' ),
				'bg'    => '#ddebc7',
				'link1' => $term( 'fresh-vegetables' ),
				'link2' => $term( 'cut-vegetables' ),
				'link3' => $term( 'frozen-vegetables' ),
			),
		),
	),
	'products'   => array(
		'items' => array(
			array( 'term' => $term( 'fruit' ), 'count' => 10 ),
			array( 'term' => $term( 'vegetables' ), 'count' => 10 ),
		),
	),
	'difference' => array(
		'title_en' => 'Our Difference',
		'title_he' => 'מה מייחד אותנו',
		'bg'       => $att( '2026/01/Rectangle-8562.png' ),
		'items'    => array(
			array( 'title_en' => 'Warm, Personal Service', 'title_he' => 'שירות חם ואישי', 'text_en' => 'Friendly, attentive, and professional care – with the welcoming service you expect in America.', 'text_he' => 'יחס חם, קשוב ומקצועי – שירות לבבי כמו שמכירים מאמריקה.', 'icon' => $att( '2026/01/Group-470717.png' ) ),
			array( 'title_en' => 'Premium Israeli-Grown Produce', 'title_he' => 'תוצרת ישראלית מובחרת', 'text_en' => 'Hand-selected fruits and vegetables, locally sourced in Israel and chosen daily at peak freshness.', 'text_he' => 'פירות וירקות מגידול ישראלי, שנבחרים ביד בכל יום בשיא הטריות.', 'icon' => $att( '2026/01/Group-470718.png' ) ),
			array( 'title_en' => 'An American Market Experience', 'title_he' => 'חוויית קנייה אמריקאית', 'text_en' => 'A clean, modern store with an authentic American atmosphere – quality, standards, and presentation inspired by the best U.S. markets.', 'text_he' => 'חנות נקייה ומודרנית באווירה אמריקאית אמיתית – איכות, סטנדרטים ותצוגה בהשראת הסופרמרקטים הטובים בארה"ב.', 'icon' => $att( '2026/01/Group-470719.png' ) ),
			array( 'title_en' => 'Reliable Home Delivery', 'title_he' => 'משלוחים עד הבית', 'text_en' => 'Fast, dependable delivery that preserves freshness – from our store straight to your door.', 'text_he' => 'משלוח מהיר ואמין ששומר על הטריות – מהחנות שלנו ישר אליכם הביתה.', 'icon' => $att( '2026/01/Group-470727.png' ) ),
		),
	),
	'videos'     => array(
		'title_en' => '',
		'title_he' => 'מה הלקוחות שלנו אומרים',
		'items'    => array(
			array( 'youtube' => 'https://www.youtube.com/watch?v=fLEZPGa9IRI', 'bg' => '#fdf0d0' ),
			array( 'youtube' => 'https://www.youtube.com/shorts/Pa2r6DM2T0U', 'bg' => '#ddebc7' ),
			array( 'youtube' => 'https://www.youtube.com/watch?v=Mwmy9XXaYQs', 'bg' => 'rgba(240,80,35,.24)' ),
		),
	),
	'hechsher'   => array(
		'title_en' => 'Highest Standard Hechsher',
		'title_he' => 'הכשר מהודר',
		'text_en'  => 'All fruits and vegetables are under the strict hechsher of בד״ץ שארית ישראל',
		'text_he'  => 'כל הפירות והירקות בהשגחה המהודרת של בד״ץ שארית ישראל',
		'items'    => array(
			array( 'image' => $att( '2026/02/Group-470739.png' ), 'alt_en' => 'Badatz Yerushalayim', 'alt_he' => 'בהשגחת הבד״ץ ירושלים' ),
			array( 'image' => $att( '2026/02/Group-470738.png' ), 'alt_en' => 'OU Kosher', 'alt_he' => 'OU כשר' ),
			array( 'image' => $att( '2026/02/Group-470737.png' ), 'alt_en' => 'Badatz Sheeris Yisrael', 'alt_he' => 'בד״ץ שארית ישראל' ),
		),
	),
);

update_option( 'shevach_home', shevach_theme_sanitize_home( $home ), true );
shevach_theme_flush_category_tree();
WP_CLI::success( 'Homepage, menus, rail icons and business details seeded.' );
