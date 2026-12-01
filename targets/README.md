# Targets

A target tells the lab what it is testing: a theme or a plugin, how its package is built, which pages to compare,
and which checks are specific to it. The lab itself (`bin/`, `php/`, `tests/`) knows nothing about any one project.

```
targets/<name>/
  target.json     what, where, how: see targets/_template/target.json (every key is explained there)
  setup.php       lab_target_setup(): menus, widgets, options that make a state repeatable
  checks/*.php    in-WordPress checks (listed in target.json, php.checks)
  specs/*.spec.js Playwright specs, run in addition to tests/browser/generic/
```

Add a target in six steps:

1. `cp -r targets/_template targets/<name>`, then edit `target.json` (slug, repo, zip name, version places, forbidden content, `runtime`, and the `ci` matrix with the project's WordPress and PHP floor; check it with `bin/lab plan <name> release`).
2. `bin/lab build <name> --src /path/to/checkout --label local` and `bin/lab test static <name> --label local` until it is green.
3. `bin/lab use <name> local && bin/lab seed && bin/lab state <name> ltr`, then open `bin/lab url` in a browser.
4. Write `setup.php` so the state looks right, then add checks and specs for what is specific to the project.
5. `bin/lab test php <name> --update` once to record the settings snapshot (themes with a Customizer), review it, commit it.
6. Open a pull request, run Actions > lab for the new target, then connect the project repository (README sections 13 and 14).

Targets for plugins use `"type": "plugin"` and `"main": "<slug>/<slug>.php"`; `bin/lab use` then links the build into
`wp-content/plugins/` and activates it.

## Plugin targets: what is different

* The plugin runs under `WP_DEFAULT_THEME` (`bin/lab use` switches to it after activating the plugin), so a front-end page test audits that theme, not the plugin: a plugin with no front end sets `axe.pages` to `[]`.
* `zip_name` and `release_url` accept `{version}` (the tag without its leading `v`) next to `{label}` and `{tag}`, for releases such as `bungaku-dxc-1.2.0.zip` under tag `v1.2.0`.
* `static.version_literals` (`[{file, pattern, count}]`) lists version numbers that live in code, such as an asset version passed to `wp_enqueue_*`: `pattern` has one capture group, `count` is how many matches are expected, and every match must equal the plugin version. `static.readme_changelog` checks that the first `= x.y.z =` entry after `== Changelog ==` in `readme.txt` is that version.
* `php.known_defects` (`{id: {enforce_from, note}}`) turns a defect found in a shipped release into a WARN until the build's version reaches `enforce_from`, and a FAIL from then on. A check declares it with `$c->known( id, name, condition, detail )`. The release that must fix it cannot ship without the fix.
* `targets/<name>/selftest.sh` may define `lab_target_selftest <target> <good-label>`: `bin/lab selftest` sources it and runs it after the generic planted faults (BungAku-DXC plants a stale version literal, an extra file and the updater defect).
* `mu-plugins/lab-classic-editor.php` (cookie `lab_classic=1` forces the classic editor) and `mu-plugins/lab-update-checks.php` (answers the wordpress.org update checks with empty, valid responses) exist for plugin specs and the real `Plugin_Upgrader` run.

