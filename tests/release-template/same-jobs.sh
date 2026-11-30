#!/usr/bin/env bash
# Proves that a release workflow uses the lab's release template where it matters.
#   tests/release-template/same-jobs.sh <template.yml> <workflow.yml>
# The `publish` job must be IDENTICAL to the template's (it holds the gate rule: no passing gate, no release, and "advisory" only
# on a manual run). The `gate` and `verify` jobs must be identical after removing what a project or the self-test sets itself:
# the `uses:` line, the `target:` value, and the test-only `source-repository:` / `release-repository:` lines.
# Comments and blank lines are ignored. Exit 0 when all three match, 1 otherwise (the differences are printed).
set -u
[ $# -eq 2 ] && [ -f "$1" ] && [ -f "$2" ] || { echo "usage: $0 <template.yml> <workflow.yml>" >&2; exit 2; }

job() { # file id [normalise]
  awk -v id="$2" '
    $0 ~ "^  " id ":[[:space:]]*$" { on = 1; print; next }
    on && /^  [A-Za-z0-9_-]+:[[:space:]]*$/ { on = 0 }
    on && /^[^ #]/ { on = 0 }
    on { print }' "$1" | sed -E '/^[[:space:]]*(#.*)?$/d'
}
norm() { sed -E '/^[[:space:]]+uses:[[:space:]]*(bungakku\/BungAku-Lab|\.\/)/d; /^[[:space:]]+(source|release)-repository:/d; s/^([[:space:]]+target:).*/\1 X/'; }

rc=0
for id in publish gate verify; do
  a="$(job "$1" "$id")"; b="$(job "$2" "$id")"
  [ -n "$a" ] || { echo "FAIL  the template has no job '$id'"; rc=1; continue; }
  [ -n "$b" ] || { echo "FAIL  the workflow has no job '$id'"; rc=1; continue; }
  if [ "$id" != publish ]; then a="$(printf '%s\n' "$a" | norm)"; b="$(printf '%s\n' "$b" | norm)"; fi
  if [ "$a" = "$b" ]; then echo "ok    job '$id' matches the template"
  else echo "FAIL  job '$id' differs from the template:"; diff <(printf '%s\n' "$a") <(printf '%s\n' "$b") | sed 's/^/        /'; rc=1; fi
done
exit $rc
