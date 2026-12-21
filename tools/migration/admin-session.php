<?php
/**
 * Test helper: log an administrator in for curl, without a password.
 *
 * Prints three lines: the logged-in cookie, the admin cookie (both "name=value"), and a nonce
 * for the action given, made for that session (the nonce is tied to the session token).
 *
 * LOCAL ONLY. Usage: wp eval-file tools/migration/admin-session.php <nonce-action>
 *
 * @package Shevach
 */

// phpcs:disable -- Dev-only test script.

if ( 'local' !== wp_get_environment_type() && ! str_contains( home_url(), 'localhost' ) ) {
	WP_CLI::error( 'Local sites only.' );
}
$users = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
if ( ! $users ) {
	WP_CLI::error( 'No administrator.' );
}
$user   = (int) $users[0];
$expire = time() + HOUR_IN_SECONDS;
$token  = WP_Session_Tokens::get_instance( $user )->create( $expire );
$logged = wp_generate_auth_cookie( $user, $expire, 'logged_in', $token );
$auth   = wp_generate_auth_cookie( $user, $expire, 'auth', $token );

$_COOKIE[ LOGGED_IN_COOKIE ] = $logged;
wp_set_current_user( $user );

echo LOGGED_IN_COOKIE . '=' . rawurlencode( $logged ) . "\n";
echo AUTH_COOKIE . '=' . rawurlencode( $auth ) . "\n";
echo wp_create_nonce( (string) ( $args[0] ?? -1 ) ) . "\n";
