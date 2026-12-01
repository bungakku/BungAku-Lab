# BungAku-DXC cases for `lab selftest`: plant a fault in a copy of the good build and prove the right suite fails (or passes).
# Sourced by bin/lib/selftest.sh, which has already planted a wrong text domain and a footer comment (and checked static and parity).
_dxc_variant() { # <label> <command...>: copy the good tree to tree/<label>, run the command inside it, zip it
  local t="$_dxc_t" label="$1"; shift
  rm -rf "$DIST_DIR/tree/$label" "$DIST_DIR/$(_t_zip "$t" "$label")"; mkdir -p "$DIST_DIR/tree/$label"
  cp -a "$DIST_DIR/tree/$_dxc_good/bungaku-dxc" "$DIST_DIR/tree/$label/bungaku-dxc"
  (cd "$DIST_DIR/tree/$label/bungaku-dxc" && "$@")
  (cd "$DIST_DIR/tree/$label" && zip -rq "$DIST_DIR/$(_t_zip "$t" "$label")" bungaku-dxc)
}
_dxc_show() { sed 's/^/      | /' <<<"$1" | tail -12 | cut -c1-260; }
_dxc_stale_literal() { sed -i "0,/'$_dxc_ver'/s//'0.0.1'/" bungaku-dxc.php; }                # one cache-bust version left behind
_dxc_extra_file()    { printf 'x\n' >selftest-extra.txt; }
_dxc_bump()          { sed -i "s/$_dxc_ver/$1/g" bungaku-dxc.php; }                          # a release that moved every version string
_dxc_fix() {                                                                                 # the fix for the updater folder, as it would be shipped (also used by selftest.yml)
  cat "$LAB_ROOT/targets/bungaku-dxc/updater-fix.php.txt" >>bungaku-dxc.php
}
lab_target_selftest() {
  local _dxc_t="$1" _dxc_good="$2" rc=0 out
  local _dxc_ver; _dxc_ver="$(sed -n 's/^ \* Version: *//p' "$DIST_DIR/tree/$2/bungaku-dxc/bungaku-dxc.php" | head -1)"
  local from; from="$(target_get "$1" php.known_defects.updater-folder.enforce_from 2>/dev/null || echo 1.2.1)"
  local L="$2-selftest"

  _dxc_variant "$L-stale" _dxc_stale_literal
  out="$(php "$LAB_ROOT/tests/static/run.php" "$1" "$DIST_DIR/tree/$L-stale" "$DIST_DIR/$(_t_zip "$1" "$L-stale")" "$L-stale" 2>&1)"
  if grep -q "FAIL all version places agree" <<<"$out"; then ok "static suite caught a stale version literal"; else warn "static suite MISSED a stale version literal"; _dxc_show "$out"; rc=1; fi

  _dxc_variant "$L-extra" _dxc_extra_file
  out="$(lab_test drift "$1" --label "$L-extra" --drift-label "$2" 2>&1)"
  if grep -q "FAIL the artifact differs" <<<"$out"; then ok "drift suite caught an extra file in the zip"; else warn "drift suite MISSED an extra file in the zip"; _dxc_show "$out"; rc=1; fi

  if grep -q upgrader_source_selection "$DIST_DIR/tree/$2/bungaku-dxc/bungaku-dxc.php"; then
    _dxc_variant v99.0.0 _dxc_bump 99.0.0                        # already fixed: it must pass where the defect is enforced
    out="$(lab_test php "$1" --label v99.0.0 2>&1)"
    if grep -qE "RESULT php pass=[0-9]+ fail=0 warn=0" <<<"$out"; then ok "php suite passes the fixed updater where the defect is enforced"; else warn "php suite does not pass the fixed updater"; _dxc_show "$out"; rc=1; fi
  else
    _dxc_variant v99.0.0 _dxc_bump 99.0.0                        # a later release that still has the defect (the label must equal the Version header)
    out="$(lab_test php "$1" --label v99.0.0 2>&1)"
    if grep -q "FAIL an update from the GitHub zipball lands.*known defect updater-folder is enforced from $from" <<<"$out"; then ok "php suite fails the updater defect from $from on"; else warn "php suite did NOT fail the updater defect in a later release"; _dxc_show "$out"; rc=1; fi
    _dxc_fix_at() { _dxc_bump 99.0.0; _dxc_fix; }
    _dxc_variant v99.0.0 _dxc_fix_at
    out="$(lab_test php "$1" --label v99.0.0 2>&1)"
    if grep -qE "RESULT php pass=[0-9]+ fail=0 warn=0" <<<"$out"; then ok "php suite passes once the updater is fixed (same version, defect enforced)"; else warn "php suite does not pass the fixed updater"; _dxc_show "$out"; rc=1; fi
  fi
  local l; for l in "$L-stale" "$L-extra" v99.0.0; do rm -rf "$DIST_DIR/tree/$l" "$DIST_DIR/$(_t_zip "$1" "$l")"; done
  return $rc
}
