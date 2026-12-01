<?php
/**
 * BungAku-DXC updater. 1) The update entry and the "View details" data, with GitHub mocked.
 * 2) A real Plugin_Upgrader run with a package shaped like GitHub's zipball (root folder owner-repo-<sha>): the new version must
 *    land in bungaku-dxc/ and no other folder may appear. This one is a known defect of v1.2.0 (target.json php.known_defects).
 */
return function ( Lab_Check $c, $t ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	global $wpdb;
	$main    = $t['main'];
	$slug    = $t['slug'];
	$px      = 'bungaku_dxc_';
	$api     = 'https://api.github.com/repos/bungakku/BungAku-DXC/releases/latest';
	$zipball = 'https://api.github.com/repos/bungakku/BungAku-DXC/zipball/v999.0.0';
	$cur     = get_plugin_data( WP_PLUGIN_DIR . '/' . $main, false, false )['Version'];

	$mode = 'ok';
	$urls = array();
	$mock = function ( $pre, $args, $url ) use ( &$mode, &$urls, $api, $zipball ) {
		if ( $url !== $api ) {
			return $pre;
		}
		$urls[] = array( $url, $args['user-agent'] ?? '' );
		if ( 'fail' === $mode ) {
			return array( 'headers' => array(), 'response' => array( 'code' => 404, 'message' => 'Not Found' ), 'cookies' => array(), 'filename' => null, 'body' => '{"message":"Not Found"}' );
		}
		$tag = 'same' === $mode ? 'v' . get_plugin_data( WP_PLUGIN_DIR . '/bungaku-dxc/bungaku-dxc.php', false, false )['Version'] : 'v999.0.0';
		return array( 'headers' => array(), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null, 'body' => json_encode( array( 'tag_name' => $tag, 'zipball_url' => $zipball, 'html_url' => 'https://github.com/bungakku/BungAku-DXC/releases/tag/' . $tag ) ) );
	};
	add_filter( 'pre_http_request', $mock, 10, 3 );
	$clear = function () use ( $wpdb ) {
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%bungaku_dxc_github_release%'" );
		wp_cache_flush();
	};
	$run = function () use ( $px, $main, $cur ) {
		return ( $px . 'check_for_update' )( (object) array( 'checked' => array( $main => $cur ), 'response' => array() ) );
	};

	// 1a. A newer release creates the update entry for the plugin file.
	$clear();
	$r = $run();
	$e = $r->response[ $main ] ?? null;
	$c->ok( 'update entry keyed by the plugin file', (bool) $e, implode( ',', array_keys( (array) $r->response ) ) );
	$c->ok( 'new_version is the tag without "v"', $e && '999.0.0' === $e->new_version, json_encode( $e ) );
	$c->ok( 'package is the release zipball', $e && $zipball === $e->package, json_encode( $e ) );
	$c->ok( 'exactly one API request', 1 === count( $urls ), count( $urls ) . ' requests' );
	$c->ok( 'a User-Agent is sent (GitHub requires one)', ! empty( $urls[0][1] ), $urls[0][1] ?? '-' );
	$run();
	$c->ok( 'the release is cached for 12 hours (no second request)', 1 === count( $urls ), count( $urls ) . ' requests' );
	$c->ok( 'the cache lives 12 hours', ( get_option( '_transient_timeout_bungaku_dxc_github_release' ) - time() ) > 11 * HOUR_IN_SECONDS );

	// 1b. Same version: no entry. GitHub error: no entry, no fatal, nothing cached.
	$clear();
	$mode = 'same';
	$r    = $run();
	$c->ok( 'no update entry when the release equals the installed version', empty( $r->response ) );
	$clear();
	$mode = 'fail';
	$r    = $run();
	$c->ok( 'no update entry and no fatal when GitHub answers 404', empty( $r->response ) );
	$c->ok( 'a failed check is not cached', false === get_transient( 'bungaku_dxc_github_release' ) );

	// 1c. "View details".
	$clear();
	$mode = 'ok';
	$info = ( $px . 'plugin_info' )( false, 'plugin_information', (object) array( 'slug' => $main ) );
	$c->ok( 'plugins_api data names the release version and package', is_object( $info ) && '999.0.0' === $info->version && $zipball === $info->download_link, json_encode( $info ) );
	$c->ok( 'plugins_api ignores other plugins', false === ( $px . 'plugin_info' )( false, 'plugin_information', (object) array( 'slug' => 'hello-dolly/hello.php' ) ) );
	$clear();

	// 2. A real update. The package is the plugin's own files in a folder named like GitHub's zipball, version 999.0.0.
	$link = WP_PLUGIN_DIR . '/' . $slug;
	if ( ! is_link( $link ) || ! WP_Filesystem() ) {
		$c->info( 'real update skipped: the build is not linked into wp-content/plugins or the filesystem is not writable' );
		remove_filter( 'pre_http_request', $mock, 10 );
		return;
	}
	$src   = realpath( $link );
	$tmp   = sys_get_temp_dir() . '/lab_dxc_upd_' . getmypid();
	$root  = 'bungakku-BungAku-DXC-0abc1234';
	$zip   = $tmp . '/zipball.zip';
	$maint = ABSPATH . '.maintenance';
	$before_dirs = array_diff( scandir( WP_PLUGIN_DIR ), array( '.', '..' ) );
	$active      = get_option( 'active_plugins' );
	$restore     = function () use ( $link, $src, $tmp, $before_dirs, $active, $maint ) {
		foreach ( array_diff( scandir( WP_PLUGIN_DIR ), array( '.', '..' ), $before_dirs ) as $d ) {
			$GLOBALS['wp_filesystem']->delete( WP_PLUGIN_DIR . '/' . $d, true );
		}
		if ( ! is_link( $link ) ) {
			$GLOBALS['wp_filesystem']->delete( $link, true );
			symlink( $src, $link );
		}
		$GLOBALS['wp_filesystem']->delete( $tmp, true );
		if ( is_file( $maint ) ) {
			unlink( $maint );
		}
		update_option( 'active_plugins', $active );
		delete_site_transient( 'update_plugins' );
	};
	register_shutdown_function( function () use ( $restore, $link ) { if ( ! is_link( $link ) ) { $restore(); } } );
	try {
		wp_mkdir_p( "$tmp/pkg" );
		copy_dir( $src, "$tmp/pkg/$root" );
		$mf = "$tmp/pkg/$root/bungaku-dxc.php";
		file_put_contents( $mf, preg_replace( '/^(\s*\*\s*Version:\s*).*$/m', '${1}999.0.0', file_get_contents( $mf ), 1 ) );
		$za = new ZipArchive();
		$za->open( $zip, ZipArchive::CREATE );
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$tmp/pkg", FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			$za->addFile( $f->getPathname(), substr( $f->getPathname(), strlen( "$tmp/pkg/" ) ) );
		}
		$za->close();

		$mode = 'ok';
		set_site_transient( 'update_plugins', $run() );
		// The package goes through core's own download_url() path: the zipball URL answers with the zip, nothing else is intercepted.
		$serve = function ( $pre, $args, $url ) use ( $zipball, $zip ) {
			if ( $url !== $zipball ) {
				return $pre;
			}
			$to = $args['filename'] ?? '';
			if ( $to ) {
				copy( $zip, $to );
			}
			return array( 'headers' => array(), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => $to ? $to : null, 'body' => $to ? '' : file_get_contents( $zip ) );
		};
		add_filter( 'pre_http_request', $serve, 10, 3 );
		unlink( $link );                       // the upgrade deletes the plugin folder: it must be a real copy, never the symlink
		copy_dir( $src, $link );
		// Core asks wordpress.org for new versions after every upgrade; the lab blocks that traffic, so keep those three out of the run.
		$after = array( 'wp_version_check', 'wp_update_plugins', 'wp_update_themes' );
		foreach ( $after as $fn ) {
			remove_action( 'upgrader_process_complete', $fn, 10 );
		}
		$skin = new Automatic_Upgrader_Skin();
		$up   = new Plugin_Upgrader( $skin );
		$res  = $up->upgrade( $main, array( 'clear_update_cache' => false ) );
		// upgrade() returns NULL when the run stopped on an error before the install step; the skin keeps the reason.
		$why = is_wp_error( $res ) ? $res : ( is_wp_error( $skin->result ) ? $skin->result : null );
		foreach ( $after as $fn ) {
			add_action( 'upgrader_process_complete', $fn, 10, 0 );
		}
		wp_cache_delete( 'plugins', 'plugins' );
		$now   = array_diff( scandir( WP_PLUGIN_DIR ), array( '.', '..' ) );
		$stray = array_values( array_diff( $now, $before_dirs ) );
		$gone  = array_values( array_diff( $before_dirs, $now ) );
		$have  = is_file( WP_PLUGIN_DIR . '/' . $main ) ? get_plugin_data( WP_PLUGIN_DIR . '/' . $main, false, false )['Version'] : 'missing';
		// An experimental job on an old WordPress may be unable to unpack the lab's own generated package (measured on 5.0: "package contains no files").
		// That says nothing about the plugin, so it is a visible WARN there; in every other job it stays a FAIL, so the known-defect gate cannot be skipped in a job that decides.
		$unpack = $why && in_array( $why->get_error_code(), array( 'incompatible_archive', 'incompatible_archive_empty' ), true ) && 'true' === getenv( 'LAB_EXPERIMENTAL' );
		if ( $unpack ) {
			$c->warn( 'Plugin_Upgrader run on this WordPress', false, 'inconclusive: this WordPress could not unpack the lab package (' . $why->get_error_code() . ': ' . $why->get_error_message() . '); the other jobs run this check' );
		} else {
			$c->ok( 'Plugin_Upgrader::upgrade() reports success', true === $res, ( $why ? $why->get_error_code() . ': ' . $why->get_error_message() : var_export( $res, true ) ) . ( true === $res ? '' : ' | upgrader said: ' . implode( ' > ', array_map( 'wp_strip_all_tags', $skin->get_upgrade_messages() ) ) ) );
			$c->known(
				'updater-folder',
				"an update from the GitHub zipball lands in $slug/ with the new version and leaves no other folder",
				'999.0.0' === $have && ! $stray && ! $gone,
				"$main is $have; new folders: " . ( $stray ? implode( ',', $stray ) : 'none' ) . '; folders that vanished: ' . ( $gone ? implode( ',', $gone ) : 'none' )
			);
		}
	} finally {
		$restore();
		remove_filter( 'pre_http_request', $mock, 10 );
		if ( isset( $serve ) ) {
			remove_filter( 'pre_http_request', $serve, 10 );
		}
		$clear();
	}
};
