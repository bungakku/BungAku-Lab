# lab plan <target> <pr|release|canary> : print the CI matrix for this target and mode as {"include":[...]} (for fromJSON in a workflow).
# Source, first match wins: target.json ci.<mode>, then ci/matrix.json <runtime>.<mode>. A string value names another mode.
lab_plan() {
  [ $# -eq 2 ] || die "usage: lab plan <target> <pr|release|canary>"
  local t="$1" mode="$2" tj
  tj="$(target_json "$t")" || exit 1
  php -r '
    list( , $tj, $cj, $mode ) = $argv;
    $t = json_decode( file_get_contents( $tj ), true ); $c = json_decode( file_get_contents( $cj ), true );
    $runtime = $t["runtime"] ?? "wordpress";
    if ( ! isset( $c[ $runtime ] ) ) { fwrite( STDERR, "no CI matrix for runtime \"$runtime\" (known: " . implode( ", ", array_diff( array_keys( $c ), array( "_help" ) ) ) . ")\n" ); exit( 1 ); }
    $m = $mode;
    for ( $i = 0; $i < 3; $i++ ) {
      $v = $t["ci"][ $m ] ?? $c[ $runtime ][ $m ] ?? null;
      if ( is_string( $v ) ) { $m = $v; continue; }
      break;
    }
    if ( ! is_array( $v ) || ! $v ) { fwrite( STDERR, "no CI matrix for mode \"$mode\" (target $runtime: pr, release, canary)\n" ); exit( 1 ); }
    foreach ( $v as $j ) { if ( empty( $j["php"] ) ) { fwrite( STDERR, "every matrix entry needs a php version\n" ); exit( 1 ); } }
    echo json_encode( array( "include" => array_values( $v ) ), JSON_UNESCAPED_SLASHES ), "\n";
  ' "$tj" "$LAB_ROOT/ci/matrix.json" "$mode"
}
