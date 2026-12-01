<?php
/** BungAku-DXC: meta box, asset loading, version strings handed to WordPress, activation cache clear. */
return function ( Lab_Check $c, $t ) {
	require_once ABSPATH . 'wp-admin/includes/admin.php'; // screen, template and plugin functions, as on an admin request
	$data = get_plugin_data( WP_PLUGIN_DIR . '/' . $t['main'], false, false );
	$ver  = $data['Version'];
	$px   = 'bungaku_dxc_';

	foreach ( array( 'add_post_meta_box', 'admin_assets', 'load_scripts', 'render_meta_box', 'check_for_update', 'plugin_info', 'clear_update_cache' ) as $f ) {
		$c->ok( "{$px}{$f}() exists", function_exists( $px . $f ) );
	}
	$c->ok( 'meta box hooked on add_meta_boxes', false !== has_action( 'add_meta_boxes', $px . 'add_post_meta_box' ) );
	$c->ok( 'assets hooked on admin_enqueue_scripts', false !== has_action( 'admin_enqueue_scripts', $px . 'admin_assets' ) );

	// Meta box: every public post type that supports the editor, and nothing else.
	global $wp_meta_boxes;
	$wp_meta_boxes = array();
	( $px . 'add_post_meta_box' )();
	foreach ( array( 'post', 'page' ) as $pt ) {
		$c->ok( "meta box 'bungaku_dxc' registered for $pt", isset( $wp_meta_boxes[ $pt ]['normal']['default']['bungaku_dxc'] ) );
	}
	$c->ok( 'no meta box on attachments (no editor support)', ! isset( $wp_meta_boxes['attachment'] ) );

	// Meta box markup: the elements the scripts look up must exist, translations use the plugin's domain, nonce present.
	ob_start();
	( $px . 'render_meta_box' )( get_post( 1 ) );
	$html = ob_get_clean();
	$ids  = array( 'bungaku-dxc-uploader', 'bungaku-dxc-upload', 'bungaku-dxc-loading', 'bungaku-dxc-inserting', 'bungaku-dxc-error-message', 'bungaku-dxc-insert', 'bungaku-dxc-visual-preview', 'bungaku-dxc-raw-preview', 'bungaku-dxc-messages', 'bungaku-dxc-upload-image-nonce', 'bungaku-dxc-upload-image-href', 'bungaku-dxc-admin-ajax-href' );
	$miss = array_filter( $ids, function ( $id ) use ( $html ) { return false === strpos( $html, 'id="' . $id . '"' ); } );
	$c->ok( 'meta box has all ' . count( $ids ) . ' elements the scripts look up', ! $miss, implode( ', ', $miss ) );
	$c->ok( 'file input accepts only .docx', false !== strpos( $html, 'accept=".docx"' ) );
	$c->ok( 'meta box carries the upload nonce field', false !== strpos( $html, 'name="bungaku_dxc_nonce"' ) );
	$c->ok( 'the media upload hrefs are admin URLs', false !== strpos( $html, esc_url( admin_url( 'async-upload.php' ) ) ) && false !== strpos( $html, esc_url( admin_url( 'admin-ajax.php' ) ) ) );

	// Assets only on the post editing screens, versioned with the plugin version.
	( $px . 'admin_assets' )( 'index.php' );
	$c->ok( 'no style on the dashboard', ! wp_style_is( 'bungaku-dxc-style', 'enqueued' ) );
	( $px . 'admin_assets' )( 'post.php' );
	$c->ok( 'style enqueued on post.php', wp_style_is( 'bungaku-dxc-style', 'enqueued' ) );
	$c->ok( "style ver equals the plugin Version ($ver)", wp_styles()->registered['bungaku-dxc-style']->ver === $ver, (string) wp_styles()->registered['bungaku-dxc-style']->ver );
	set_current_screen( 'post' );
	$GLOBALS['post'] = get_post( 1 );
	( $px . 'load_scripts' )();
	foreach ( array( 'bungaku-dxc-editor', 'bungaku-dxc-tabs' ) as $h ) {
		$c->ok( "script $h enqueued on the post screen", wp_script_is( $h, 'enqueued' ) );
		$c->ok( "script $h ver equals the plugin Version ($ver)", wp_scripts()->registered[ $h ]->ver === $ver, (string) wp_scripts()->registered[ $h ]->ver );
		$src = wp_scripts()->registered[ $h ]->src;
		$c->ok( "script $h file is in the build", is_file( WP_PLUGIN_DIR . '/' . $t['slug'] . '/' . basename( $src ) ), $src );
	}
	wp_dequeue_script( 'bungaku-dxc-editor' );
	wp_dequeue_script( 'bungaku-dxc-tabs' );
	set_current_screen( 'dashboard' );
	$GLOBALS['post'] = null;
	( $px . 'load_scripts' )();
	$c->ok( 'no scripts outside the post screens', ! wp_script_is( 'bungaku-dxc-editor', 'enqueued' ) );

	// Activation and deactivation clear the cached GitHub release.
	set_transient( 'bungaku_dxc_github_release', array( 'tag_name' => 'v0' ), HOUR_IN_SECONDS );
	( $px . 'clear_update_cache' )();
	$c->ok( 'clear_update_cache() deletes the release transient', false === get_transient( 'bungaku_dxc_github_release' ) );
	$c->ok( 'activation and deactivation hooks call it', false !== has_action( 'activate_' . $t['main'], $px . 'clear_update_cache' ) && false !== has_action( 'deactivate_' . $t['main'], $px . 'clear_update_cache' ) );
};
