<?php
/**
 * Writes report.json and report.md for one `lab check` run (one CI job).
 * php make.php <target> <target.json> <label> <source-kind> <zip-file> <base-label|-> <base-kind|-> <base-zip|-> <summary.tsv> <out-dir>
 * summary.tsv: one line per suite: name <TAB> exit-code <TAB> the suite's RESULT line.
 * Environment (all optional): WP_DIR, DIST_DIR, LAB_BROWSERS, LAB_JOB_NAME, LAB_EXPERIMENTAL, LAB_ROOT.
 */
if ( 11 !== $argc ) {
	fwrite( STDERR, "usage: make.php <target> <target.json> <label> <source-kind> <zip> <base-label|-> <base-kind|-> <base-zip|-> <summary.tsv> <out-dir>\n" );
	exit( 2 );
}
list( , $target, $tjson, $label, $kind, $zip, $base_label, $base_kind, $base_zip, $tsv, $out ) = $argv;
$t   = json_decode( (string) file_get_contents( $tjson ), true );
$env = static function ( $k, $d = '' ) { $v = getenv( $k ); return false === $v || '' === $v ? $d : $v; };

$suites = array();
foreach ( (array) file( $tsv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
	$f = explode( "\t", $line, 3 );
	if ( count( $f ) < 2 ) { continue; }
	$res = array( 'pass' => null, 'fail' => null, 'warn' => null );
	foreach ( $res as $k => $_ ) { if ( isset( $f[2] ) && preg_match( '/\b' . $k . '=(\d+)/', $f[2], $m ) ) { $res[ $k ] = (int) $m[1]; } }
	$suites[] = array( 'name' => $f[0], 'result' => 0 === (int) $f[1] ? 'pass' : 'fail' ) + $res;
}

$version = '';
$sf      = $t['static'] ?? array();
$tree    = $env( 'DIST_DIR' ) . '/tree/' . $label . '/' . ( $t['slug'] ?? '' ) . '/' . ( $sf['main_file'] ?? '' );
if ( ! empty( $sf['main_file'] ) && is_file( $tree ) && preg_match( '/^[ \t\/*#@]*' . preg_quote( $sf['version_header'] ?? 'Version', '/' ) . ':[ \t]*(.+?)\s*$/mi', (string) file_get_contents( $tree, false, null, 0, 8192 ), $m ) ) {
	$version = $m[1];
}
$wp = '';
$wpv = $env( 'WP_DIR' ) . '/wp-includes/version.php';
if ( is_file( $wpv ) && preg_match( "/\\\$wp_version = '([^']+)'/", (string) file_get_contents( $wpv ), $m ) ) { $wp = $m[1]; }
$commit = '';
if ( $env( 'LAB_ROOT' ) ) { $commit = trim( (string) @shell_exec( 'git -C ' . escapeshellarg( $env( 'LAB_ROOT' ) ) . ' rev-parse HEAD 2>/dev/null' ) ); }

$failed = array_filter( $suites, static function ( $s ) { return 'pass' !== $s['result']; } );
$report = array(
	'schema'      => 1,
	'result'      => $suites && ! $failed ? 'pass' : 'fail',
	'target'      => $target,
	'type'        => $t['type'] ?? '',
	'runtime'     => $t['runtime'] ?? 'wordpress',
	'label'       => $label,
	'version'     => $version,
	'source'      => array( 'kind' => $kind, 'zip' => basename( $zip ), 'sha256' => is_file( $zip ) ? hash_file( 'sha256', $zip ) : '' ),
	'base'        => '-' === $base_label ? null : array( 'label' => $base_label, 'kind' => $base_kind, 'sha256' => ( '-' !== $base_zip && is_file( $base_zip ) ) ? hash_file( 'sha256', $base_zip ) : '' ),
	'environment' => array( 'php' => PHP_VERSION, 'wordpress' => $wp, 'browsers' => $env( 'LAB_BROWSERS' ), 'job' => $env( 'LAB_JOB_NAME' ), 'experimental' => 'true' === $env( 'LAB_EXPERIMENTAL' ) ),
	'lab_commit'  => $commit,
	'generated'   => gmdate( 'c' ),
	'suites'      => $suites,
);
if ( ! is_dir( $out ) ) { mkdir( $out, 0777, true ); }
file_put_contents( "$out/report.json", json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );

$md  = '## Lab report: ' . $target . ' ' . $label . ' (' . strtoupper( $report['result'] ) . ")\n\n";
$md .= '| | |' . "\n|---|---|\n";
$md .= '| Version in the build | ' . ( $version ?: '-' ) . " |\n| Source | $kind, `" . basename( $zip ) . "` |\n| sha256 | `" . ( $report['source']['sha256'] ?: '-' ) . "` |\n";
$md .= '| Compared with | ' . ( $report['base'] ? $base_label . ' (' . $base_kind . ')' : 'nothing' ) . " |\n";
$md .= '| Environment | PHP ' . PHP_VERSION . ', WordPress ' . ( $wp ?: '?' ) . ', browsers ' . ( $env( 'LAB_BROWSERS' ) ?: '-' ) . " |\n";
$md .= '| Lab commit | `' . ( $commit ?: '-' ) . "` |\n\n| Suite | Result | Pass | Fail | Warn |\n|---|---|--:|--:|--:|\n";
foreach ( $suites as $s ) { $md .= '| ' . $s['name'] . ' | ' . strtoupper( $s['result'] ) . ' | ' . ( $s['pass'] ?? '-' ) . ' | ' . ( $s['fail'] ?? '-' ) . ' | ' . ( $s['warn'] ?? '-' ) . " |\n"; }
file_put_contents( "$out/report.md", $md );
