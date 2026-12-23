# WP Club Manager

WordPress plugin for sports club websites: clubs, players, staff, matches, league tables,
rosters and sponsors. Free on WordPress.org. Premium addons and the Victory theme build on
its hooks and templates, so treat public functions, hooks, meta keys and template paths as
an API.

- Requires PHP 7.4 and WordPress 4.9 (`readme.txt` header). No PHP 8-only syntax, and
  remember hook signatures that changed in later WordPress versions.
- Prefixes: `wpcm_` for functions, meta and options, `WPCM_` for classes. Text domain
  `wp-club-manager`.
- Branches: work off `develop`, PRs go to `develop`. `master` is the released code.

## Layout

| Path | What |
|------|------|
| `wpclubmanager.php` | Bootstrap: `WPCM()` returns the `WP_Club_Manager` singleton |
| `includes/class-wp-club-manager.php` | Constants, includes, hooks |
| `includes/class-wpcm-post-types.php` | Post types and taxonomies |
| `includes/class-wpcm-install.php` | Activation, roles and capabilities, update routines |
| `includes/updates/` | One-off update routines |
| `includes/wpcm-*-functions.php` | Global helpers: stats, standings, matches, players |
| `includes/admin/` | Admin screens, meta boxes (`post-types/meta-boxes/`), importers, setup wizard |
| `includes/shortcodes/`, `includes/class-wpcm-blocks.php` | Shortcodes, and blocks that render them |
| `includes/class-wpcm-cache-helper.php` | Shortcode output cache, invalidated by a version number |
| `templates/` | Front-end templates. Themes override them in `wp-club-manager/`, and Victory does |
| `assets/js/` | Admin, front-end, blocks and vendor JS. Sites load the `.min.js` copies |

Post types: `wpcm_club`, `wpcm_player`, `wpcm_staff`, `wpcm_match`, `wpcm_sponsor`,
`wpcm_table`, `wpcm_roster`. Taxonomies: `wpcm_comp`, `wpcm_season`, `wpcm_team`,
`wpcm_position`, `wpcm_jobs`, `wpcm_venue` (venue details are term meta).

Two modes, from the `wpcm_mode` option (`is_club_mode()`): club mode, for one club's site,
uses a default club (`wpcm_default_club`), teams and rosters; league mode has no default
club, and players belong to clubs through `_wpcm_player_club`. Test both.

## Before you change anything

These are the bugs that got past CI and review before. Check each one that applies.

- **Find every reader and writer.** For any meta key, option, hook, function or template
  you change, grep the whole plugin for every other place that reads or writes it, and
  make them agree.
- **Same field, different stored values.** Save paths don't always store the same value:
  the match edit screen saves a ticked friendly as `yes`, quick edit as `1`. Check what
  each path stores: edit screen, quick edit, bulk edit, CSV importers, REST, the setup
  wizard. Use `wpcm_is_friendly()` for friendlies.
- **Absent is not empty.** A save handler must not clear a field just because it wasn't in
  the request. Quick edit, bulk edit, REST and other plugins calling `wp_update_post()`
  don't send every meta box.
- **Totals that must agree.** Player appearances and substitute appearances count the same
  matches (`wpcm_played_competitive_match_meta_query()`): played, not a friendly, not
  postponed.
- **Existing sites.** One-off update routines run once per site with an option flag, never
  behind `version_compare()`: released versions are already installed, and a routine gated
  on one of them never runs there. If existing users will see different output or totals,
  say so in the PR.
- **Theme overrides.** Changing a template's variables or markup can break themes that
  override it.
- **JavaScript.** Sites load `.min.js`. After changing any file in `assets/js/`, vendor files
  included, run `./node_modules/.bin/grunt uglify` and commit the `.min.js`. A vendor file
  you patch goes in `Gruntfile.js`'s uglify list. CI fails on a stale `.min.js`. Leave
  `SCRIPT_DEBUG` on in `.wp-env.json`: the E2E guard needs jQuery Migrate's warnings,
  which the minified Migrate hides.
- **Shortcode cache.** Output is cached in transients keyed by a version number that save,
  trash, term and settings hooks bump. New data paths need to bump it too.

## Checks

```bash
composer install
vendor/bin/phpcs                                      # 0 errors; warnings don't fail CI
vendor/bin/phpstan analyse --memory-limit=2G          # CI runs it on PHP 8.2
cd tests && ../vendor/bin/codecept run wpunit         # needs tests/.env.local, see below
npx @wordpress/env start && npx playwright test       # E2E on wp-env, port 8889
npm install --legacy-peer-deps --ignore-scripts && ./node_modules/.bin/grunt uglify
```

- WPUnit tests (Codeception and wp-browser) are in `tests/wpunit/`. For a local run, copy
  `tests/codeception.dist.yml` to `tests/codeception.yml` and put the database settings in
  `tests/.env.local`; both are gitignored.
- Write the failing test first, and seed data the way the real save paths store it, not
  values picked to suit the fix.
- PHPStan: fix new errors. Never add them to `phpstan-baseline.neon`. When a fix makes a
  baseline entry stale, delete that entry.
- E2E tests marked `test.fixme` are known bugs with open issues.

## Releases

Feature PRs don't change version numbers or the changelog. At release, `develop` merges
into `master`, the version is bumped in `wpclubmanager.php` (header and
`WP_Club_Manager::instance()`), `readme.txt` (`Stable Tag`, changelog) and `package.json`,
the changelog is written from the merged PR titles, and a `v*` tag deploys to WordPress.org.
`.distignore` decides what ships.

## Don't edit

- `includes/WPCM_Plugin_Updater.php`: the EDD updater, third party.
- `includes/libraries/`: bundled libraries.
- `vendor/`, `node_modules/`.
