<?php
/**
 * PHPUnit bootstrap for unit tests: no WordPress, only the few functions the
 * classes under test call, stubbed.
 *
 * Runs once per translation plugin (composer test): LANG_BACKEND=wpml,
 * polylang or none loads the shared package's fake WPML or fake Polylang.
 */

require dirname( __DIR__ ) . '/vendor/autoload.php';
require dirname( __DIR__ ) . '/vendor/lauzis/wp-plugin-packages/bootstrap.php';

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['__yolsa_test_filters'] = array();

function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['__yolsa_test_filters'][ $tag ][] = array( $callback, $accepted_args );
	return true;
}

function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	return add_filter( $tag, $callback, $priority, $accepted_args );
}

function has_filter( $tag, $callback = false ) {
	return ! empty( $GLOBALS['__yolsa_test_filters'][ $tag ] );
}

function has_action( $tag, $callback = false ) {
	return has_filter( $tag, $callback );
}

function apply_filters( $tag, $value, ...$args ) {
	foreach ( $GLOBALS['__yolsa_test_filters'][ $tag ] ?? array() as list( $callback, $count ) ) {
		$value = $callback( ...array_slice( array_merge( array( $value ), $args ), 0, max( 1, $count ) ) );
	}
	return $value;
}

function is_post_type_viewable( $post_type ) {
	return in_array( $post_type, array( 'post', 'page', 'attachment', 'product' ), true );
}

function do_action( $tag, ...$args ) {
	foreach ( $GLOBALS['__yolsa_test_filters'][ $tag ] ?? array() as list( $callback, $count ) ) {
		$callback( ...array_slice( $args, 0, $count ) );
	}
}

function get_locale() {
	return 'en_US';
}

#[\AllowDynamicProperties]
class WP_Post {
	public function __construct( array $data = array() ) {
		foreach ( $data as $key => $value ) {
			$this->$key = $value;
		}
	}
}

// The shared library loads on plugins_loaded, which never fires here.
WpPackages_Registry::boot();

require dirname( __DIR__ ) . '/vendor/lauzis/wp-plugin-packages/testing/load.php';
\Lauzis\WpPackages\Testing\load_language_backend( getenv( 'LANG_BACKEND' ) ?: 'none' );
require dirname( __DIR__ ) . '/vendor/lauzis/wp-plugin-packages/testing/wp-functions.php';

