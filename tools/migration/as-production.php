<?php
/**
 * Test helper: make WordPress report the "production" environment, before wp-config runs.
 * Usage: wp --require=tools/migration/as-production.php ...
 *
 * @package Shevach
 */

// phpcs:disable -- Dev-only test script.

if ( ! defined( 'WP_ENVIRONMENT_TYPE' ) ) {
	define( 'WP_ENVIRONMENT_TYPE', 'production' );
}
