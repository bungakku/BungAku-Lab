<?php
/**
 * Plugin Name: Lab update checks
 * Description: wp-admin asks api.wordpress.org for core, plugin and theme updates. The lab blocks outside traffic, so answer those three
 *              requests with "nothing to update". Keeps admin pages quiet (no PHP warnings in debug.log) and fast.
 */
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		if ( 'api.wordpress.org' !== wp_parse_url( $url, PHP_URL_HOST ) ) {
			return $pre;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( false !== strpos( $path, '/plugins/update-check/' ) ) {
			$body = array( 'plugins' => array(), 'translations' => array(), 'no_update' => array() );
		} elseif ( false !== strpos( $path, '/themes/update-check/' ) ) {
			$body = array( 'themes' => array(), 'translations' => array(), 'no_update' => array() );
		} elseif ( false !== strpos( $path, '/core/version-check/' ) ) {
			$body = array( 'offers' => array(), 'translations' => array() );
		} else {
			return $pre;
		}
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);
