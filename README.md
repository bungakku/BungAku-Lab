# BungAku-Lab

A small, reusable test lab for WordPress themes and plugins: **PHP + MariaDB + WordPress core + headless browsers (Playwright)**, driven by one command, `bin/lab`.

It answers one question before every release: *does the package that will be published still work, and did anything change that I did not mean to change?*

```
bin/lab check bungaku-theme v1.8.0 --base v1.7.99
```

builds the package from the git tag, installs it into a real WordPress, and runs four suites:

| Suite | What it does | Needs |
| --- | --- | --- |
| **static** | The built zip itself: one root folder, no repo-only files, version equal in every place, `php -l` / `node --check`, forbidden strings absent, text domain on every translation call, required headers | PHP, Node |
| **php** | Inside WordPress: the build is active and loads, every Customizer callback is callable, the settings inventory equals the committed snapshot, target checks (for BungAku-Theme: title-accent cases, GitHub updater), `debug.log` stays clean | WordPress + database |
| **browser** | Playwright: every page in LTR and RTL at 360 / 768 / 1280 px (status, script errors, PHP messages, horizontal overflow), axe accessibility, plus the target's own specs (header, mobile drawer, accent colour, Customizer) | a browser |
| **parity** | The same pages served by the previous and the new build in three states (front page = posts, static page, RTL), normalised and diffed. Every changed line must be explained by a rule in an allow file | two builds |

Everything that fails prints one line saying what and where; the full logs are kept under `.lab/reports/`.

**Many projects.** The lab is also the central test and release-validation system for the BungAku projects: each project repository calls its reusable GitHub Actions workflows, pinned to a commit. See sections 12 to 18.

---

## 1. Lanes: where to run it

Pick by what your machine can do. They all run the same suites.

| Lane | How | Status in this repo |
| --- | --- | --- |
| **B. Linux native** (also WSL2 on Windows 11) | `bin/lab install` starts a private MariaDB (socket only, no TCP port) and PHP's built-in server | **Verified** on Ubuntu 24.04, PHP 8.3.6, MariaDB 10.11.14, Node 22, Playwright 1.63.0 with Chromium 158, WordPress 7.1.5 and 7.0.2 (BungAku-Theme v1.8.0 passes every suite on both) |
| **A. GitHub Actions** | `.github/workflows/lab.yml`: PHP matrix, real MariaDB service, Chromium + Firefox + WebKit, reports as artifacts | **Verified** (run 4 min 43 s, 6 jobs in parallel): PHP 7.4, 8.1, 8.3, 8.4 on WordPress 7.1.5 and PHP 8.3 on WordPress trunk (7.3-alpha), each with Chromium, Firefox and WebKit, plus a floor job, WordPress 5.0 on PHP 7.3 with Chromium only. BungAku-Theme v1.8.0 vs v1.7.99 passes every suite on all six (static 22, php 29, parity 30, browser 112 or 38 on the Chromium-only floor job) |
| **Docker** | `docker-compose.yml`: a `db` service (MariaDB) and a `lab` service (PHP + Node + Playwright image); `.github/workflows/docker.yml` builds the image, starts the stack and runs one check inside the container | **Verified** on GitHub Actions: `docker.yml` (manual dispatch, Chromium only) was green on both runs. Browsers are covered by Lane A; this lane proves the image, the compose file and the entrypoint |

Not included: a WordPress Playground lane. Playground runs PHP as WebAssembly on SQLite, which differs from production (MariaDB), so it would not test what you ship.

Older WordPress is measured: the floor job runs WordPress 5.0 on PHP 7.3 (the oldest WordPress BungAku-Theme declares), and the same suites also passed on WordPress 5.3, 5.9, 6.0 and 7.0. Not covered: Windows (decision: not added; use WSL2 or Lane A) and real Safari (WebKit is the engine, not the browser). Run the workflow by hand: Actions > lab > Run workflow, give the tag and the previous tag.

**Windows 10 note.** Playwright's supported systems are Windows 11, Windows Server 2019+ and WSL. On Windows 10, or on a machine with about 4 GB of RAM, use Lane A (GitHub Actions) or a Linux install. Docker Desktop on Windows needs about 8 GB for its virtual machine.

---

## 2. Requirements (Lane B)

| Tool | Version | Check |
| --- | --- | --- |
| bash, curl, git, tar, unzip, zip, diff | any recent | `bin/lab doctor` |
| PHP CLI | 7.4 or newer, **8.3 recommended**, with `mysqli mbstring dom xml json openssl fileinfo` (recommended: `curl zip gd intl exif`) | `bin/lab doctor` |
| MariaDB server | 10.11, 11.4 or 11.8 (the versions WordPress recommends) | `bin/lab doctor` |
| Node.js | 20 or newer (Playwright 1.63 requires it) | `bin/lab doctor` |
| Memory | about 1.5 GB free with Chromium | `bin/lab doctor` |

Ubuntu / Debian:

```bash
sudo apt install php-cli php-mysql php-mbstring php-xml php-curl php-zip php-gd php-intl \
                 mariadb-server git unzip zip curl
# Node 20+ from your usual source (nvm, NodeSource, ...)
```

The system MariaDB service does not need to run; the lab starts its own private copy inside `.lab/`.

Browser system libraries (Linux only, once): `sudo npx playwright install-deps`.

---

## 3. Quick start

```bash
git clone https://github.com/bungakku/BungAku-Lab.git && cd BungAku-Lab
bin/lab doctor                      # prerequisites
bin/lab install                     # WordPress core, npm packages, Chromium, database, WordPress install
bin/lab check bungaku-theme latest  # build the newest tag, seed, run all suites
```

Before a release:

```bash
bin/lab check bungaku-theme v1.8.1 --base v1.8.0
```

`check` accepts a tag (built from the target's GitHub repo) or `latest`. To test work that is not tagged yet:

```bash
bin/lab build bungaku-theme --src /path/to/BungAku-Theme --label v1.8.1-rc
bin/lab test all bungaku-theme --label v1.8.1-rc
```

After you publish, prove the published zip is the zip you tested:

```bash
bin/lab verify bungaku-theme v1.8.1
```

Measured in the sandbox on a fresh directory (browsers already present, GitHub reachable): install about 10 s, full `check` with parity about 80 s.

---

## 4. Commands

| Command | What it does |
| --- | --- |
| `doctor` | Checks prerequisites and versions; exits 1 when something required is missing |
| `install [--wp VER] [--source auto\|zip\|git\|dir:PATH] [--no-browsers] [--browsers LIST]` | Fetches WordPress core into `.lab/wp`, runs `npm ci`, installs browsers, creates the database, installs WordPress. Idempotent. A different `--wp` version replaces core and rebuilds the database |
| `up` / `down` / `status` / `url` | Start or stop the database and web server; show versions and state; print the site URL |
| `reset` | Fresh database and WordPress install; core and builds stay; the current build is re-activated |
| `clean [--all]` | Delete reports, builds and cache; `--all` removes the whole `.lab/` directory |
| `build <target> [REF\|latest] [--src DIR] [--zip FILE] [--label NAME]` | Builds `.lab/dist/<zip>` and an unpacked tree. From a git tag, a local directory, or an existing zip. A zip is the artifact: it is kept byte for byte, so the static suite and the report's sha256 describe the real file |
| `verify <target> TAG [--zip FILE] [--src DIR] [--assets JSON] [--expect-sha256 H]` | Compares the published release with the lab build (downloaded from `release_url`, or the given `--zip`; the build is of the tag, or of `--src`). `--assets` (from `gh release view TAG --json assets`) requires exactly one `.zip` asset with the right name, because the theme updater takes the first `.zip` it finds. `--expect-sha256` requires the published zip to be byte-identical to the artifact that passed the gate |
| `use <target> LABEL` | Links a build into `wp-content/` and activates it |
| `seed [--force]` | Demo content: 12 posts with fixed distinct dates, 3 categories, tags, 2 pages, a main and a footer menu, one media file |
| `state <target> NAME [--mods JSON]` | Puts the site into a named, repeatable state (target setup, front page, optional theme mods) |
| `test <suite\|all> <target> [options]` | Runs suites (`static`, `php`, `browser`, `parity`, `drift`). Options: `--label`, `--base`, `--allow FILE\|none`, `--drift-label L`, `--mods-base JSON`, `--mods-new JSON`, `--browsers chromium,firefox,webkit`, `--grep TEXT`, `--update`, `--verbose` |
| `check <target> [REF] [--src DIR \| --zip FILE] [--base REF2 \| --base-zip FILE [--base-label L]] [--allow FILE] [--rebuild] [--verify]` | Build or take the version under test, activate, seed and run everything, then write `.lab/reports/report.json` and `report.md`. `REF` is a git tag (or `latest`); with `--src` or `--zip` it only names the version. `--src` tests a checkout (a pull request). `--zip` tests that exact release zip; with `--src` as well it adds the **drift** suite: the zip must equal the lab build of its source. `--base` (a tag) or `--base-zip` (the previous release zip) turns on the parity suite |
| `plan <target> <pr\|release\|canary>` | Prints the CI matrix of a target as JSON (the workflows feed it to `fromJSON`) |
| `selftest <target> LABEL` | Plants two faults in a copy of a good build and proves the static and parity suites catch them |
| `eval '<php>'` / `eval FILE` | Runs PHP inside WordPress |
| `db [SQL]` | MariaDB shell or a single query (own-database mode) |

Exit code 0 = every suite passed, 1 = something failed. Advisory findings (WARN) never fail a run.

Outside the lab: `bin/pin-lab` pins a project's workflows to a lab commit (section 18).

---

## 5. Reading the results

```
suite     result   pass  fail  warn
static    PASS       22     0     2
php       PASS       29     0     0
browser   PASS       38     0     6
parity    PASS       30     0     0
reports: .lab/reports/run-20261126-235215-all
```

* **FAIL** lines name the check and the evidence. Re-run one suite with `--verbose` to see every check, or open `.lab/reports/<run>/<suite>.log`.
* **WARN** is information, not a failure. Examples on BungAku-Theme v1.8.0: style.css has no `Requires at least` / `Requires PHP` header; axe reports two moderate whole-page findings (heading order in the Recent Posts widget, a duplicate search landmark at 360 px). Fix them when you choose to.
* A failing browser test leaves a screenshot in `.lab/reports/<run>/browser-artifacts/`.
* `debug.log`: after the php and browser suites the lab fails the run if WordPress logged any PHP warning, notice, deprecation or fatal error. A copy is kept as `debug-<suite>.log`.

### Parity and allow files

Parity is how a release proves it changed only what it meant to. Both builds are served in the same WordPress, under the same slug, in three states; version strings and build fingerprints are normalised; then every changed line must match a rule:

```json
{ "rules": [ { "id": "bundled-logo-link-added", "match": "class=\"custom-logo-link\".*bungaku-logo-mark\\.png" } ] }
```

Save it as `expected/<target>/parity-allow-<label>.json` and `check` picks it up automatically. Rules may be limited with `"pages": [...]` and `"states": [...]`. The output shows how many pages each rule explained: a rule that explains nothing is stale. `--allow none` compares strictly.

Example from BungAku-Theme v1.8.0: against v1.7.99, default settings give 30 pages explained by two rules (the new default logo link and the reflowed line around it); with *Show a logo in the header* switched off (`--mods-new '{"show_logo": false}' --allow none`) all 30 pages are identical.

### Settings snapshot

For themes with a Customizer the php suite compares every registered setting and control (id, default, transport, sanitize callback, section) with `expected/<target>/inventory.json`. When a release changes settings on purpose:

```bash
bin/lab test php bungaku-theme --update     # rewrite the snapshot
git diff expected/                          # review it, then commit it with the release
```

---

## 6. Configuration

Order of precedence: environment variable, then `lab.env` (not committed, see `lab.env.example`), then `versions.env`.

| Variable | Default | Meaning |
| --- | --- | --- |
| `WP_VERSION` | `7.1.5` | WordPress under test: a tag, a release candidate tag (`7.2-RC2`), or `trunk` |
| `WP_SOURCE` | `auto` | `auto` = wordpress.org zip, then the GitHub mirror; `zip`; `git`; `dir:/path` |
| `LAB_HOME` | `./.lab` | Where everything generated lives |
| `LAB_HOST`, `LAB_PORT` | `127.0.0.1`, `8080` | Site address (one lab per port: use another `LAB_HOME` and `LAB_PORT` to run two) |
| `LAB_BROWSERS` | `chromium` | `chromium`, `firefox`, `webkit`, comma separated |
| `DB_MODE` | `own` | `own` = private MariaDB over a socket; `external` = an existing server (`DB_HOST`, `DB_PORT`, `DB_ROOT_USER`, `DB_ROOT_PASS` to create the database and user) |
| `LAB_ALLOW_HTTP` | unset | Set to `1` to let WordPress make outgoing requests (they are blocked by default) |

Matrix examples:

```bash
WP_VERSION=7.0.2 bin/lab install && bin/lab check bungaku-theme latest   # another core
bin/lab test browser bungaku-theme --browsers chromium,firefox,webkit    # more browsers
bin/lab install --browsers firefox,webkit                                 # first install them
```

Pinned versions live only in `versions.env` and `package.json` (`@playwright/test` and `axe-core` are exact versions, with a lock file).

---

## 7. What the lab changes about WordPress

It is a throw-away test site, configured for repeatable results:

* `wp-config.php` is generated by `bin/lab up`; `WP_DEBUG` is on, errors go to `.lab/reports/debug.log`, never to the page.
* Cron, automatic updates and outgoing HTTP requests are off. `wp_mail()` reports success without sending (mu-plugin `lab-mail`).
* The site listens on loopback only (Docker: published on localhost). An mu-plugin (`lab-autologin`) lets the tests log in as admin with a secret token, only from 127.0.0.1 / ::1. Never expose this site to a network.
* RTL is forced per request with the cookie `lab_rtl=1` (mu-plugin `lab-rtl`); no language pack is needed.
* The classic editor is forced per request with the cookie `lab_classic=1` (mu-plugin `lab-classic-editor`); the wordpress.org update checks get an empty, valid answer instead of a blocked request (mu-plugin `lab-update-checks`).
* The web server runs with `realpath_cache_size=0` and opcache off because `lab use` swaps the theme symlink at run time.

---

## 8. Repository layout

```
bin/lab, bin/lib/*.sh      the command line (bash)
php/                       helpers that load WordPress: install, seed, use, state, config, router
mu-plugins/                autologin, rtl, mail, classic-editor, update-checks (linked into the test site)
seed/                      demo content and the test logo
tests/static  tests/php  tests/parity  tests/browser    the suites; browser/lib.js is shared by specs
targets/<name>/            one folder per project under test (target.json, setup.php, checks/, specs/)
targets/_template/         start here for a new project; targets/README.md explains it
expected/<name>/           committed snapshots: settings inventory, parity allow files
docker/, docker-compose.yml                            the Docker lane
ci/matrix.json                                         default CI matrix per runtime and mode (targets override it)
templates/workflows/                                   caller workflows to copy into a project repository
bin/pin-lab                                            pins a project's workflows to a lab commit
tests/report/                                          report.json / report.md writer and the matrix merger
.github/workflows/                                     lab.yml (manual + weekly canary), check.yml and verify.yml (reusable),
                                                       selftest.yml, docker.yml
.lab/                      generated, ignored: wp, db, dist (builds), reports, run, state
```

### Adding another project

See `targets/README.md` and section 13. In short: copy `targets/_template`, fill in `target.json`, build from a local checkout, make `static` green, write `setup.php` and the checks and specs that are specific to the project. Plugin targets (`"type": "plugin"`) are supported: the build is linked into `wp-content/plugins/` and activated. A plugin target was smoke-tested once with a three-file plugin (static, php and browser suites ran); no real plugin has been run through the lab yet (BungAku-DXC is the planned first one).

---

## 9. Troubleshooting

| Symptom | Cause and fix |
| --- | --- |
| `port 8080 is already in use` | Another program owns it. Set `LAB_PORT` (and `LAB_HOME` if a second lab runs) |
| `database did not start` | Read `.lab/run/mariadb.log`. Running as root needs a `mysql` user (the MariaDB package creates it). A stale socket: `bin/lab down`, then `bin/lab up` |
| `mariadb-install-db not found` | Install the MariaDB *server* package, or use `DB_MODE=external` |
| `zip download failed, falling back to git` | wordpress.org was unreachable; the GitHub mirror is used instead. Expected behind restrictive proxies |
| Browser fails to launch (Linux) | `sudo npx playwright install-deps`, then `bin/lab doctor` |
| `browser firefox missing` | `bin/lab install --browsers firefox` (needs access to the Playwright download host) |
| A theme change does not show up | The theme is a symlink to a build in `.lab/dist/tree/<label>`; rebuild (`check --rebuild`) or `bin/lab build ... --label NAME` again, then `bin/lab use` |
| Menus or widgets missing after `use` | Run `bin/lab state <target> ltr`; `use` only activates, `state` applies the target setup |
| Results differ between runs | Seeded posts need distinct dates (the lab sets them); do not edit content in the running site, run `bin/lab reset` instead |
| `FAIL debug.log has N PHP warning...` | Real PHP messages from WordPress or the target; the offending lines are printed and saved in the run folder |
| Windows: `bad interpreter` / `\r` errors | Line endings were converted; `.gitattributes` forces LF, run `git add --renormalize .` |
| Out of memory | Close other programs; the lab itself uses a 64 MB InnoDB buffer, Chromium is the large part |

Everything the lab writes is under `LAB_HOME`; `bin/lab clean --all` returns the machine to its previous state.

---

## 10. Maintenance

* **New WordPress release.** Change `WP_VERSION` in `versions.env`, run `bin/lab install` and `bin/lab check <target> latest`. Compare with the previous version before committing the change.
* **New Playwright release.** Change the version in `package.json`, `versions.env`, `docker/Dockerfile` default and `docker-compose.yml` together, `npm install`, run `bin/lab doctor` and a full check. Browser versions follow Playwright.
* **Release routine for a target.** `bin/lab check <target> <tag> --base <previous>`; add or adjust `expected/<target>/parity-allow-<tag>.json` for intended changes; `test php --update` when settings changed; publish; `bin/lab verify <target> <tag>`.
* **Keep the lab honest.** Run `bin/lab selftest <target> <label>` after changing a suite: it must still catch the planted faults.
* **Changing a workflow or a suite.** Run `actionlint` on `.github/workflows/*.yml` (`.github/actionlint.yaml` already allows the `job.workflow_*` contexts), then the `selftest` workflow, before merging. Projects adopt the change only through the pin procedure in section 18.
* **Targets age.** When a theme or plugin gains a feature, add a check or spec for it in the same release; when it renames something, update `forbidden_content` and the parity normalisation.

---

## 11. Limits

* One WordPress site per `LAB_HOME`; tests run one at a time because they change the site's state.
* Lane A runs Chromium, Firefox and WebKit (the floor job and the Docker lane: Chromium only). WebKit is a stand-in for Safari, not Safari itself; real devices and screen readers are outside the lab.
* The media-library upload flow of the Customizer logo control is not driven by a test; the logo is set through the database.
* Plugin targets are supported but only smoke-tested. The `php-app` runtime for flat-file CMS projects, and targets that live in a private project repository, are planned and not implemented.
* PHP helpers are written to run on PHP 7.4 and newer but were executed only on 8.3.

---

## 12. Many projects: how the pieces fit

The lab (this repository, public) holds the suites, one folder per project under `targets/`, and reusable GitHub Actions workflows. A project repository holds only a thin **caller workflow** that points at the lab, pinned to a commit. Everything runs on GitHub; nothing needs a local machine or a chat session.

| Workflow | Where it runs | What it does |
| --- | --- | --- |
| `check.yml` (reusable) | called by a project, or by `lab.yml` | Plans the matrix (`bin/lab plan`), runs `bin/lab check` in every matrix job with a real MariaDB service, merges the per-job reports into one |
| `verify.yml` (reusable) | called after a release is published | Checks the published release: exactly one `.zip` asset, equal to the lab build of the tag, identical to the gated artifact |
| `lab.yml` | the lab | Manual run of one target and tag (`mode: release`), plus the weekly canary over every target's latest release; opens an issue when the canary fails |
| `selftest.yml` | the lab | Proves the gate passes a good zip and rejects bad ones (section 18) |
| `docker.yml` | the lab | The Docker lane (section 1) |

Where the settings live: a project's `targets/<name>/target.json` (what the package is, how it is built, which floor versions to test) is **central, in this repository**, together with its project-specific checks and specs. The project repository holds only the caller. A project whose repository is private should not publish its package layout here; keeping its target configuration in the private repository, with only generic rules in the public lab, is planned (see section 11) and is not available yet.

`runtime` in `target.json` says what environment a project needs. `wordpress` (the default, the only one implemented) installs WordPress with MariaDB. A `php-app` runtime for flat-file CMS projects is planned.

---

## 13. Register a new project

1. `cp -r targets/_template targets/<name>` and edit `target.json`: `type` (theme or plugin), `runtime`, `slug`, `repo`, `release_url`, `zip_name`, the `build` rules and the `static` expectations. The build rules must **mirror the project's release workflow**; the drift suite proves it (section 16).
2. Set the `ci` block to the project's floor: the oldest WordPress and PHP it declares (`Requires at least`, `Requires PHP`), as an experimental Chromium-only job like BungAku-Theme's. Omit `ci` to use the defaults in `ci/matrix.json`. `bin/lab plan <name> release` prints the result.
3. `bin/lab build <name> --src /path/to/checkout --label local`, then `bin/lab test static <name> --label local` until it is green.
4. Write `setup.php` and the checks and specs that belong to the project (section 15). `bin/lab test all <name> --label local` must pass.
5. Open a pull request here. Before merging, run **Actions > lab** with the new target and its latest tag.
6. After the merge, tag the lab and connect the project repository (section 14).

---

## 14. Connect a project repository

Copy the templates from `templates/workflows/` into the project:

* `lab-pr.yml` becomes `.github/workflows/lab.yml`: runs the lab on every pull request (`mode: pr`, one PHP/WordPress combination, Chromium only, the PR's code built with the target's rules).
* `release-gate.yml` is a complete release workflow: **build, gate, publish, verify**. Adapt its `build` job to the project (or merge the `gate`, `publish` and `verify` jobs into the existing release workflow) and set `target`.

Then pin them to a lab release (the references ship with a placeholder that `pin-lab` replaces):

```
bin/pin-lab vX.Y.Z .github/workflows/lab.yml .github/workflows/release.yml
bin/pin-lab --check .github/workflows/lab.yml .github/workflows/release.yml
```

Rules the callers follow:

* The lab is referenced by a **full commit SHA**, never by `@v1` or a branch (`pin-lab --check` rejects anything else). A tag can move; a SHA cannot, so a project only ever runs lab code it has adopted on purpose (section 18).
* Permissions: `contents: read` at the top. Only the release workflow's `publish` job has `contents: write`. No secrets, tokens or PATs are used or needed; the checks use the repository's own `GITHUB_TOKEN`.
* Pull requests use the `pull_request` event, never `pull_request_target`, so a fork's code never runs with write access.
* To block merging on a red lab check, mark it a required status check in the repository's branch protection or ruleset. The check appears on a pull request as `lab / PHP 8.3 / WP pinned` (confirm the exact name on the first pull request before marking it required).

---

## 15. Project-specific tests

The lab does not force one test set on every project. `suites` are generic (static package rules, PHP inside WordPress, browser, parity); what a project adds is its own:

* `targets/<name>/checks/*.php`: in-WordPress checks, listed in `target.json` under `php.checks`.
* `targets/<name>/specs/*.spec.js`: Playwright specs, run in addition to `tests/browser/generic/`.
* `targets/<name>/setup.php`: menus, widgets and options that make a state repeatable.
* `targets/<name>/selftest.sh`: optional, extra planted faults for `bin/lab selftest` (see `targets/README.md`, plugin targets).
* `expected/<name>/`: committed snapshots (settings inventory, parity allow files).
* `target.json`: forbidden content, required headers, the text domain, the `ci` matrix.

A different kind of project (a flat-file CMS, its themes and extensions) gets its own `runtime` and its own rules; it is not forced through WordPress tests.

---

## 16. Release validation: before, during, after

**Before tagging.** Run **Actions > lab** with the project, the new tag's *previous* release as `base`, and the candidate as `ref` once it is tagged, or rely on the pull request check while developing.

**During the release (the gate).** The release workflow builds the zip, then calls `check.yml` with that exact zip. The lab:

1. builds the target from the checked-out source with its own rules and requires the zip to **equal** it (the `drift` suite: the release workflow and `target.json` must agree);
2. runs `static`, `php` and `browser` on the full matrix, on the zip itself;
3. downloads the previous release's zip asset and runs `parity` between it and the new zip (a parity difference must be explained in `expected/<name>/parity-allow-<tag>.json` or by the workflow's `allow` input);
4. writes the report.

`publish` has `needs: gate`: **a failed mandatory job means nothing is published.** The tag stays; fix the problem, delete the tag and tag again. Experimental jobs (trunk, the oldest PHP, the WordPress floor) can fail without blocking; they are listed in the report. For a dry run, start the release workflow by hand with `publish` = false.

Escape hatch: the template accepts `gate: advisory` on a **manual** run only (never on a tag push), for the case where the lab itself is broken. The run then publishes with a warning in its summary.

**After publishing.** `verify.yml` runs as the last job of the same release run (a release created with `GITHUB_TOKEN` cannot trigger another workflow). It fails unless the release has exactly one `.zip` asset with the right name, the published zip equals the lab build of the tag, and the published zip is byte-identical to the gated artifact (sha256).

---

## 17. Reports and notifications

Every `bin/lab check` writes `.lab/reports/report.json` and `report.md`: target, label, version found in the build, source (git, src or zip), the zip's sha256, the base compared with, PHP and WordPress versions, browsers, lab commit, and pass/fail/warn per suite.

| Where | What | Kept |
| --- | --- | --- |
| The run's summary page | The merged report: one row per matrix job | with the run |
| Artifact `<report-name>-full-*` | The whole `.lab/reports` of a job (logs, screenshots, diffs) | 14 days |
| Artifact `lab-report` (or the caller's `report-name`) | The merged `lab-report.json` and `lab-report.md` | 90 days |
| Release asset `lab-report-<tag>.json` | The merged report, attached by the release workflow; not a `.zip`, so the theme updater ignores it | permanent |

The overall result counts mandatory jobs only; a failed experimental job is shown as such and does not fail the run.

Notifications use GitHub's own: a red check on a pull request, an email to whoever pushed a tag whose release run failed, and, for the weekly canary (it tests the latest release of every target against current WordPress and PHP), an **issue in this repository** that is reopened or commented on while the problem lasts. No tokens are involved beyond the run's `GITHUB_TOKEN` (`issues: write` on that one job).

---

## 18. Update a project to a new lab version, and test lab changes

Projects never follow the lab's `main`. To adopt a new version:

1. Merge the lab change; run **Actions > selftest** (a good zip must pass, and a wrong text domain, a zip that differs from its source, and a wrong published zip must each be rejected) and **Actions > lab**; both must be green.
2. Tag the lab: `git tag -a vX.Y.Z -m "..."`, `git push origin vX.Y.Z`.
3. In each project, on a branch: `bin/pin-lab vX.Y.Z <the project's lab workflow files>`, then `bin/pin-lab --check ...`, and open a pull request. That pull request runs the **new** lab version against the project; merge only when it is green.
4. To roll back, pin the previous tag the same way.

`pin-lab` resolves the tag to the commit it points at (annotated or lightweight) and writes `@<40-hex SHA> # vX.Y.Z`, so the pin stays readable. `bin/pin-lab --sha <SHA> <files>` pins a commit that has no tag yet.

`selftest.yml` builds the BungAku-Theme zip with the same steps as the theme's `release-zip.yml` and plants the faults itself, so it also catches a lab change that makes the gate too lenient. A "bad" job there is green only when the gate rejects the zip.

`selftest.yml` also has a second suite, **release** (Actions > selftest > Run workflow, `suite` = release), which runs `templates/workflows/release-gate.yml` for real: build, gate, publish and verify, in a throwaway tag and release of the lab itself (named like the BungAku-Theme tag, `v1.8.0` by default; BungAku-Theme is only read). Run it after changing the template, `check.yml` or `verify.yml`. Its cases, each ending with a job **release suite / outcomes are as expected** as the verdict (the run itself is red by design when the gate must fail):

| Case | Inputs | Must happen |
|---|---|---|
| good zip | `fault` none, `gate` enforce | gate green, release published with exactly one zip and `lab-report-<tag>.json`, zip byte-identical to the gated artifact, verify green |
| bad zip | `fault` static | gate red, **nothing published**, no tag, no release |
| advisory | `fault` static, `gate` advisory | gate red, published anyway with a warning, report says FAIL, verify runs and rejects the zip |
| dry run | `publish` false | gate green, nothing published |
| push event | push a branch or tag named `selftest-push-<n>` | gate red, nothing published: advisory is impossible without dispatch inputs |

A guard refuses to run when the lab already has a tag or release with that name, and a cleanup job deletes the throwaway release, tag and trigger ref afterwards. `tests/release-template/same-jobs.sh <template> <release.yml>` proves that a project's `publish` job is identical to the template's (it holds the rule: no passing gate, no release) and that `gate` and `verify` are identical apart from the `uses:` line and the `target:` value; run it on a project's release workflow in the pull request that adds the gate.

License: GPL-2.0-or-later (see `LICENSE`).
