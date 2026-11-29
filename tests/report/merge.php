<?php
/**
 * Merges the report.json files of all matrix jobs into one lab-report.json and lab-report.md.
 * php merge.php <dir-with-report.json-files-at-any-depth> <out-dir>
 * Overall result: pass when at least one job reported and every non-experimental job passed.
 */
if ( 3 !== $argc ) { fwrite( STDERR, "usage: merge.php <reports-dir> <out-dir>\n" ); exit( 2 ); }
list( , $dir, $out ) = $argv;
$runs = array();
$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	if ( 'report.json' === $f->getFilename() ) {
		$r = json_decode( (string) file_get_contents( $f->getPathname() ), true );
		if ( is_array( $r ) ) { $runs[] = $r; }
	}
}
usort( $runs, static function ( $a, $b ) { return strcmp( $a['environment']['job'] ?? '', $b['environment']['job'] ?? '' ); } );
$mandatory = array_filter( $runs, static function ( $r ) { return empty( $r['environment']['experimental'] ); } );
$bad       = array_filter( $mandatory, static function ( $r ) { return 'pass' !== $r['result']; } );
$first     = $runs[0] ?? array();
$merged    = array(
	'schema'    => 1,
	'result'    => $mandatory && ! $bad ? 'pass' : 'fail',
	'note'      => $runs ? '' : 'no job produced a report (the run failed before the tests)',
	'target'    => $first['target'] ?? '',
	'label'     => $first['label'] ?? '',
	'version'   => $first['version'] ?? '',
	'source'    => $first['source'] ?? null,
	'base'      => $first['base'] ?? null,
	'lab_commit' => $first['lab_commit'] ?? '',
	'generated' => gmdate( 'c' ),
	'runs'      => $runs,
);
if ( ! is_dir( $out ) ) { mkdir( $out, 0777, true ); }
file_put_contents( "$out/lab-report.json", json_encode( $merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );

$md  = '## Lab report: ' . ( $merged['target'] ?: '?' ) . ' ' . $merged['label'] . ' (' . strtoupper( $merged['result'] ) . ")\n\n";
if ( $merged['note'] ) { $md .= '**' . $merged['note'] . "**\n\n"; }
if ( $first ) {
	$md .= 'Version in the build: ' . ( $merged['version'] ?: '-' ) . ' · sha256 `' . ( $first['source']['sha256'] ?? '-' ) . '`' . ( $first['base'] ? ' · compared with ' . $first['base']['label'] : '' ) . ' · lab `' . substr( $merged['lab_commit'], 0, 12 ) . "`\n\n";
}
$md .= "| Job | Result | PHP | WordPress | Suites (pass/fail/warn) |\n|---|---|---|---|---|\n";
foreach ( $runs as $r ) {
	$cells = array();
	foreach ( $r['suites'] as $s ) { $cells[] = $s['name'] . ' ' . ( $s['pass'] ?? '-' ) . '/' . ( $s['fail'] ?? '-' ) . '/' . ( $s['warn'] ?? '-' ); }
	$md .= '| ' . ( $r['environment']['job'] ?: '-' ) . ( ! empty( $r['environment']['experimental'] ) ? ' (experimental)' : '' ) . ' | ' . strtoupper( $r['result'] ) . ' | ' . $r['environment']['php'] . ' | ' . ( $r['environment']['wordpress'] ?: '?' ) . ' | ' . implode( ', ', $cells ) . " |\n";
}
file_put_contents( "$out/lab-report.md", $md );
