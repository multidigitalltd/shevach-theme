<?php
/**
 * The live site's homepage (banners, marquee, categories, carousels, difference, videos,
 * hechsher), captured from its public pages. Images are the live site's own uploads.
 *
 * @package Shevach\Theme
 *
 * @param callable $att  Uploads path (YYYY/MM/file) -> attachment ID (0 when missing).
 * @param callable $term Product category slug -> term ID (0 when missing).
 */

defined( 'ABSPATH' ) || exit;

return static function ( callable $att, callable $term ): array {
	$banner         = static fn( array $a ) => array_merge(
		array(
			'title_en'  => '',
			'title_he'  => '',
			'text_en'   => '',
			'text_he'   => '',
			'button_en' => '',
			'button_he' => '',
			'term'      => 0,
			'url'       => '',
			'image'     => 0,
			'bg'        => '',
			'color'     => '',
		),
		$a
	);
	$fruit_platters = $term( 'fruit-platters' );
	$veg_platters   = $term( 'vegetable-platters' );

	return array(
		'general'    => array(
			'heading_icon' => $att( '2026/01/Group-470668.png' ),
			'footer_image' => $att( '2026/02/ChatGPT_Image_Jul_6__2025__02_21_35_PM-removebg-preview1-1.png' ),
		),
		'hero'       => array(
			'items' => array(
				$banner(
					array(
						'title_en'  => 'Fruit Platters',
						'title_he'  => 'מגשי פירות',
						'text_en'   => 'Fresh, beautiful fruit — perfect for Shabbos, Yom Tov, simchos & parties.',
						'text_he'   => 'פירות טריים ומרהיבים – מושלמים לשבתות, לחגים, לשמחות ולאירועים.',
						'button_en' => 'Shop Fruit Platters>>',
						'button_he' => 'למגשי הפירות >>',
						'term'      => $fruit_platters,
						'image'     => $att( '2026/02/Fruit-platter-removebg-preview.webp' ),
						'bg'        => 'rgba(140,197,64,.52)',
					)
				),
				$banner(
					array(
						'title_en'  => 'Fruit Platters',
						'title_he'  => 'מגשי פירות',
						'text_en'   => 'Fresh, beautiful fruit — perfect for Shabbos, Yom Tov, simchos & parties.',
						'text_he'   => 'פירות טריים ומרהיבים – מושלמים לשבתות, לחגים, לשמחות ולאירועים.',
						'button_en' => 'Shop Fruit Platters>>',
						'button_he' => 'למגשי הפירות >>',
						'term'      => $fruit_platters,
						'image'     => $att( '2026/01/Gemini_Generated_Image_ljd8rcljd8rcljd8-removebg-preview-1.webp' ),
						'bg'        => 'rgba(255,218,118,.53)',
					)
				),
			),
		),
		'promos'     => array(
			'items' => array(
				$banner(
					array(
						'title_en'  => 'Fruit Platters',
						'title_he'  => 'מגשי פירות',
						'text_en'   => 'Fresh, beautiful fruit for Shabbos, Yom Tov & simchos',
						'text_he'   => 'פירות טריים ומרהיבים לשבת, לחג ולשמחות',
						'button_en' => 'Shop Fruit Platters >>',
						'button_he' => 'למגשי הפירות >>',
						'term'      => $fruit_platters,
						'image'     => $att( '2026/02/Fruit-platter-removebg-preview.webp' ),
						'bg'        => '#ffda76',
					)
				),
				$banner(
					array(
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
					)
				),
			),
		),
		'marquee'    => array(
			'items' => array(
				array(
					'text_en' => 'Fast delivery across the Jerusalem area',
					'text_he' => 'משלוחים מהירים בכל אזור ירושלים',
					'icon'    => $att( '2026/01/Group-470541.svg' ),
				),
				array(
					'text_en' => 'Fresh products every day',
					'text_he' => 'סחורה טרייה בכל יום',
					'icon'    => $att( '2026/01/Group-470540.svg' ),
				),
				array(
					'text_en' => '24/6 support — always here for you',
					'text_he' => 'שירות 24/6 — תמיד כאן בשבילכם',
					'icon'    => $att( '2026/01/Group-470542.svg' ),
				),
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
				array(
					'term'  => $term( 'fruit' ),
					'count' => 10,
				),
				array(
					'term'  => $term( 'vegetables' ),
					'count' => 10,
				),
			),
		),
		'difference' => array(
			'title_en' => 'Our Difference',
			'title_he' => 'מה מייחד אותנו',
			'bg'       => $att( '2026/01/Rectangle-8562.png' ),
			'items'    => array(
				array(
					'title_en' => 'Warm, Personal Service',
					'title_he' => 'שירות חם ואישי',
					'text_en'  => 'Friendly, attentive, and professional care – with the welcoming service you expect in America.',
					'text_he'  => 'יחס חם, קשוב ומקצועי – שירות לבבי כמו שמכירים מאמריקה.',
					'icon'     => $att( '2026/01/Group-470717.png' ),
				),
				array(
					'title_en' => 'Premium Israeli-Grown Produce',
					'title_he' => 'תוצרת ישראלית מובחרת',
					'text_en'  => 'Hand-selected fruits and vegetables, locally sourced in Israel and chosen daily at peak freshness.',
					'text_he'  => 'פירות וירקות מגידול ישראלי, שנבחרים ביד בכל יום בשיא הטריות.',
					'icon'     => $att( '2026/01/Group-470718.png' ),
				),
				array(
					'title_en' => 'An American Market Experience',
					'title_he' => 'חוויית קנייה אמריקאית',
					'text_en'  => 'A clean, modern store with an authentic American atmosphere – quality, standards, and presentation inspired by the best U.S. markets.',
					'text_he'  => 'חנות נקייה ומודרנית באווירה אמריקאית אמיתית – איכות, סטנדרטים ותצוגה בהשראת הסופרמרקטים הטובים בארה"ב.',
					'icon'     => $att( '2026/01/Group-470719.png' ),
				),
				array(
					'title_en' => 'Reliable Home Delivery',
					'title_he' => 'משלוחים עד הבית',
					'text_en'  => 'Fast, dependable delivery that preserves freshness – from our store straight to your door.',
					'text_he'  => 'משלוח מהיר ואמין ששומר על הטריות – מהחנות שלנו ישר אליכם הביתה.',
					'icon'     => $att( '2026/01/Group-470727.png' ),
				),
			),
		),
		'videos'     => array(
			'title_en' => '',
			'title_he' => 'מה הלקוחות שלנו אומרים',
			'items'    => array(
				array(
					'youtube' => 'https://www.youtube.com/watch?v=fLEZPGa9IRI',
					'bg'      => '#fdf0d0',
				),
				array(
					'youtube' => 'https://www.youtube.com/shorts/Pa2r6DM2T0U',
					'bg'      => '#ddebc7',
				),
				array(
					'youtube' => 'https://www.youtube.com/watch?v=Mwmy9XXaYQs',
					'bg'      => 'rgba(240,80,35,.24)',
				),
			),
		),
		'hechsher'   => array(
			'title_en' => 'Highest Standard Hechsher',
			'title_he' => 'הכשר מהודר',
			'text_en'  => 'All fruits and vegetables are under the strict hechsher of בד״ץ שארית ישראל',
			'text_he'  => 'כל הפירות והירקות בהשגחה המהודרת של בד״ץ שארית ישראל',
			'items'    => array(
				array(
					'image'  => $att( '2026/02/Group-470739.png' ),
					'alt_en' => 'Badatz Yerushalayim',
					'alt_he' => 'בהשגחת הבד״ץ ירושלים',
				),
				array(
					'image'  => $att( '2026/02/Group-470738.png' ),
					'alt_en' => 'OU Kosher',
					'alt_he' => 'OU כשר',
				),
				array(
					'image'  => $att( '2026/02/Group-470737.png' ),
					'alt_en' => 'Badatz Sheeris Yisrael',
					'alt_he' => 'בד״ץ שארית ישראל',
				),
			),
		),
	);
};
