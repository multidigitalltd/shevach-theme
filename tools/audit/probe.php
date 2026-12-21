<?php
/**
 * Audit probe (LOCAL ONLY, copied into mu-plugins by tools/audit/runtime.sh and removed after).
 *
 * For each request it records, in wp-content/shevach-audit.jsonl: the URL, the number of
 * database queries, queries repeated 3+ times (N+1 suspects) and who ran them, the PHP
 * notices/warnings/deprecations raised, the peak memory and the generation time.
 *
 * @package Shevach
 */

// phpcs:disable -- Dev-only audit helper.

if ( 'local' !== wp_get_environment_type() ) {
	return;
}
if ( ! defined( 'SAVEQUERIES' ) ) {
	define( 'SAVEQUERIES', true );
}

$GLOBALS['shevach_audit_errors'] = array();
$GLOBALS['shevach_audit_start']  = microtime( true );

set_error_handler(
	static function ( $no, $msg, $file, $line ) {
		$GLOBALS['shevach_audit_errors'][] = array(
			'type' => $no,
			'msg'  => $msg,
			'file' => str_replace( ABSPATH, '', (string) $file ),
			'line' => $line,
		);
		return false; // Let WordPress log it as usual.
	},
	E_ALL
);

register_shutdown_function(
	static function () {
		global $wpdb;
		$uri = $_SERVER['REQUEST_URI'] ?? '';
		if ( '' === $uri || str_contains( $uri, '/wp-admin/' ) || str_contains( $uri, 'wp-cron' ) || str_contains( $uri, 'favicon' ) ) {
			return;
		}
		$last = error_get_last();
		if ( $last && in_array( $last['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			$GLOBALS['shevach_audit_errors'][] = array( 'type' => $last['type'], 'msg' => $last['message'], 'file' => $last['file'], 'line' => $last['line'] );
		}
		$queries = is_array( $wpdb->queries ) ? $wpdb->queries : array();
		$seen    = array();
		foreach ( $queries as $q ) {
			$sql = preg_replace( '/\s+/', ' ', (string) $q[0] );
			$key = md5( $sql );
			if ( ! isset( $seen[ $key ] ) ) {
				$seen[ $key ] = array( 'n' => 0, 'sql' => substr( $sql, 0, 200 ), 'caller' => '' );
			}
			++$seen[ $key ]['n'];
			$seen[ $key ]['caller'] = substr( (string) $q[2], -300 );
		}
		$repeated = array_values( array_filter( $seen, static fn( $s ) => $s['n'] >= 3 ) );
		$ours     = 0;
		foreach ( $queries as $q ) {
			if ( preg_match( '/shevach/i', (string) $q[2] ) ) {
				++$ours;
			}
		}
		$line = wp_json_encode(
			array(
				'uri'      => $uri,
				'method'   => $_SERVER['REQUEST_METHOD'] ?? '',
				'queries'  => count( $queries ),
				'ours'     => $ours,
				'repeated' => $repeated,
				'errors'   => $GLOBALS['shevach_audit_errors'],
				'ms'       => (int) round( ( microtime( true ) - $GLOBALS['shevach_audit_start'] ) * 1000 ),
				'mem_mb'   => round( memory_get_peak_usage() / 1048576, 1 ),
			),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		file_put_contents( WP_CONTENT_DIR . '/shevach-audit.jsonl', $line . "\n", FILE_APPEND | LOCK_EX );
	}
);
