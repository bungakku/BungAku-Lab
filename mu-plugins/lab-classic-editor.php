<?php
/**
 * Plugin Name: Lab classic editor
 * Description: Serves the classic editor (TinyMCE) instead of the block editor when the request carries the cookie lab_classic=1.
 */
add_filter(
	'use_block_editor_for_post',
	function ( $use ) {
		return empty( $_COOKIE['lab_classic'] ) ? $use : false;
	},
	100
);
