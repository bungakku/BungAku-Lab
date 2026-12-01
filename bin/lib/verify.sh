# lab verify <target> <tag> [--zip FILE] [--src DIR] [--assets JSON] [--expect-sha256 HEX]
# The published GitHub release must carry the package it should, and nothing that confuses the updater.
#   --assets JSON       release asset list (`gh release view TAG --json assets`): exactly one .zip, named as target.json zip_name.
#   --zip FILE          the published zip, already downloaded (default: download release_url from target.json).
#   --expect-sha256 H   the published zip must be byte-identical to the artifact that passed the gate.
#   --src DIR           compare with the lab build of this checkout (default: the lab clones the tag from target.json repo).
. "$LAB_ROOT/bin/lib/build.sh"
_v_zipname() { php -r '$j=json_decode(file_get_contents($argv[1]),true); echo str_replace(array("{label}","{version}"),array($argv[2],preg_replace("/^v(?=[0-9])/","",$argv[2])),$j["zip_name"]);' "$(target_json "$1")" "$2"; }
lab_verify() {
  [ $# -ge 2 ] || die "usage: lab verify <target> <tag> [--zip FILE] [--src DIR] [--assets JSON] [--expect-sha256 HEX]"
  local t="$1" tag="$2"; shift 2; target_dir "$t" >/dev/null
  local pub="" src="" assets="" sha=""
  while [ $# -gt 0 ]; do case "$1" in
    --zip) pub="$2"; shift 2 ;; --src) src="$2"; shift 2 ;; --assets) assets="$2"; shift 2 ;; --expect-sha256) sha="$2"; shift 2 ;;
    *) die "unknown option: $1" ;; esac; done
  [ -z "$pub" ] || [ -f "$pub" ] || die "no such zip: $pub"
  [ -z "$assets" ] || [ -f "$assets" ] || die "no such file: $assets"
  [ -z "$src" ] || [ -d "$src" ] || die "no such directory: $src"
  local expected url; expected="$(_v_zipname "$t" "$tag")"
  url="$(php -r '$j=json_decode(file_get_contents($argv[1]),true); echo str_replace(array("{tag}","{version}"),array($argv[2],preg_replace("/^v(?=[0-9])/","",$argv[2])),$j["release_url"]);' "$(target_json "$t")" "$tag")"
  mkstate

  if [ -n "$assets" ]; then
    php -r '$j=json_decode(file_get_contents($argv[1]),true); $a=is_array($j)&&isset($j["assets"])?$j["assets"]:(array)$j;
      $z=array_values(array_filter(array_column($a,"name"),function($n){return preg_match("/\.zip$/i",$n);}));
      if(count($z)!==1){ fwrite(STDERR,"release has ".count($z)." .zip assets (".implode(", ",$z)."); it must have exactly one, because the theme updater takes the first .zip it finds\n"); exit(1);}
      if($z[0]!==$argv[2]){ fwrite(STDERR,"the .zip asset is named \"".$z[0]."\", expected \"".$argv[2]."\"\n"); exit(1);}' "$assets" "$expected" || die "release assets are wrong"
    ok "release has exactly one .zip asset, $expected"
  fi

  local w="$DIST_DIR/.verify-$tag"; rm -rf "$w"; mkdir -p "$w/a" "$w/b"
  if [ -n "$pub" ]; then cp -f "$pub" "$w/release.zip"
  else info "downloading $url"; curl -fsSL --connect-timeout 10 --max-time 180 "$url" -o "$w/release.zip" || die "could not download the release asset (not published yet, or network blocked)"; fi

  if [ -n "$sha" ]; then
    local got; got="$(sha256sum "$w/release.zip" | cut -d' ' -f1)"
    [ "$got" = "$sha" ] || die "the published zip (sha256 $got) is not the artifact that passed the gate (sha256 $sha)"
    ok "published zip is byte-identical to the gated artifact"
  fi

  local mine
  if [ -n "$src" ]; then
    local ver=""; [[ "$tag" =~ ^v?[0-9]+\.[0-9]+ ]] && ver="${tag#v}"
    lab_build "$t" --src "$src" --label "$tag-verify" ${ver:+--version "$ver"} || exit 1; mine="$DIST_DIR/$(_v_zipname "$t" "$tag-verify")"
  else
    mine="$DIST_DIR/$expected"; [ -f "$mine" ] || lab_build "$t" "$tag" || exit 1
  fi
  unzip -q "$mine" -d "$w/a" && unzip -q "$w/release.zip" -d "$w/b" || die "unzip failed"
  if diff -r "$w/a" "$w/b" >"$w/diff.txt"; then
    ok "published $(basename "$url") matches the lab build ($(unzip -Z1 "$w/release.zip" | grep -vc '/$') files)"; rm -rf "$w"
  else head -20 "$w/diff.txt"; die "published zip differs from the lab build (details: $w/diff.txt)"; fi
}
