# lab check <target> [REF|latest] [--src DIR | --zip FILE] [--label L] [--version V]
#           [--base REF2 | --base-zip FILE [--base-label L]] [--allow FILE] [--rebuild] [--verify]
# The whole pre-release routine in one command: build (or take) the version under test, run every suite, optionally
# compare with the previous release, and write .lab/reports/report.json and report.md.
#   REF           git tag to build from, or "latest". With --src or --zip it only names the version (the label).
#   --src DIR     test a checkout (a pull request, or a tag the caller checked out), built with the target's build rules.
#   --zip FILE    test this exact zip, the release artifact. Together with --src the zip is also compared with the lab
#                 build of DIR (the "drift" suite): the release workflow and target.json must produce the same files.
#   --base-zip F  previous release zip for the parity suite (named by --base-label, default "base").
. "$LAB_ROOT/bin/lib/test.sh"; . "$LAB_ROOT/bin/lib/verify.sh"
_CHECK_USAGE="usage: lab check <target> [REF|latest] [--src DIR | --zip FILE] [--label L] [--version V] [--base REF2 | --base-zip FILE [--base-label L]] [--allow FILE] [--rebuild] [--verify]"

lab_check() {
  [ $# -ge 1 ] || die "$_CHECK_USAGE"
  local t="$1"; shift; target_dir "$t" >/dev/null
  local ref="" src="" zip="" label="" version="" base="" base_zip="" base_label="" rebuild=0 verify=0 args=()
  [ $# -gt 0 ] && [[ "$1" != -* ]] && { ref="$1"; shift; }
  while [ $# -gt 0 ]; do case "$1" in
    --src) src="$2"; shift 2 ;; --zip) zip="$2"; shift 2 ;; --label) label="$2"; shift 2 ;; --version) version="$2"; shift 2 ;;
    --base) base="$2"; shift 2 ;; --base-zip) base_zip="$2"; shift 2 ;; --base-label) base_label="$2"; shift 2 ;;
    --allow) args+=(--allow "$2"); shift 2 ;;
    --mods-base|--mods-new|--browsers|--grep) args+=("$1" "$2"); shift 2 ;;
    --rebuild) rebuild=1; shift ;; --verify) verify=1; shift ;; *) die "unknown option: $1" ;; esac; done
  [ -n "$ref$src$zip" ] || die "$_CHECK_USAGE"
  [ -z "$zip" ] || [ -f "$zip" ] || die "no such zip: $zip"
  [ -z "$src" ] || [ -d "$src" ] || die "no such directory: $src"
  [ -z "$base" ] || [ -z "$base_zip" ] || die "give --base or --base-zip, not both"
  [ -z "$base_zip" ] || [ -f "$base_zip" ] || die "no such zip: $base_zip"
  . "$LAB_ROOT/bin/lib/build.sh"
  if [ -n "$ref" ]; then ref="$(resolve_ref "$t" "$ref")"; [ -n "$ref" ] || die "could not resolve the ref"; info "ref: $ref"; fi
  [ -n "$label" ] || label="${ref:-$( [ -n "$zip" ] && basename "$zip" .zip || echo src )}"
  [ -n "$version" ] || { [[ "$ref" =~ ^v?[0-9]+\.[0-9]+ ]] && version="${ref#v}"; }
  mkstate; lab_up >/dev/null

  local kind=git drift_label="" base_kind="-"
  if [ -n "$zip" ]; then
    kind=zip; lab_build "$t" --zip "$zip" --label "$label" || exit 1
    if [ -n "$src" ]; then   # the artifact against its own source: the drift suite
      drift_label="$label-src"; lab_build "$t" --src "$src" --label "$drift_label" ${version:+--version "$version"} || exit 1
    fi
  elif [ -n "$src" ]; then
    kind=src; lab_build "$t" --src "$src" --label "$label" ${version:+--version "$version"} || exit 1
  else
    [ "$rebuild" = 1 ] && rm -rf "$DIST_DIR/tree/$label"
    _ensure_build "$t" "$label"
  fi

  if [ -n "$base_zip" ]; then
    base_label="${base_label:-base}"; [ "$base_label" != "$label" ] || die "--base-label must differ from the label under test ($label)"
    base_kind=zip; lab_build "$t" --zip "$base_zip" --label "$base_label" || exit 1; args+=(--base "$base_label")
  elif [ -n "$base" ]; then
    base_label="$base"; base_kind=git; args+=(--base "$base")
  fi

  LAB_SUMMARY=(); LAB_RUN_DIR=""
  lab_test all "$t" --label "$label" "${args[@]}" ${drift_label:+--drift-label "$drift_label"}; local rc=$?

  # report.json / report.md: what ran, against what, with which result (CI uploads them and merges them across the matrix)
  local tsv="$REPORT_DIR/.summary.tsv" row s r line zipfile
  : >"$tsv"; for row in "${LAB_SUMMARY[@]}"; do IFS='|' read -r s r line <<<"$row"; printf '%s\t%s\t%s\n' "$s" "$r" "$line" >>"$tsv"; done
  zipfile="$DIST_DIR/$(_t_zip "$t" "$label")"
  php "$LAB_ROOT/tests/report/make.php" "$t" "$(target_json "$t")" "$label" "$kind" "$zipfile" "${base_label:--}" "$base_kind" "${base_zip:--}" "$tsv" "$REPORT_DIR" \
    && info "report: $REPORT_DIR/report.md" || warn "could not write the report"
  rm -f "$tsv"

  if [ "$verify" = 1 ]; then lab_verify "$t" "$label" || rc=1; fi
  return $rc
}
