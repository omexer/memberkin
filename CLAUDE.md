# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Memberkin is a WordPress membership plugin (levels, Stripe/PayPal billing, content restriction, member pages, emails). PHP ≥ 8.1, WP ≥ 6.9, requires the sodium extension. The repo is the plugin directory inside a local WordPress install (`../../..` is the site root). A separate paid add-on, Memberkin Pro (detected via `MEMBERKIN_PRO_VERSION`), extends it through hooks — the free plugin must work fully without it.

## Commands

```bash
composer install                 # dev deps (phpunit, wp-phpunit, WPCS)
composer test                    # all PHPUnit suites (unit + integration)
composer test:unit               # unit suite only (tests/Unit)
vendor/bin/phpunit --testsuite integration
vendor/bin/phpunit --filter test_method_name           # single test
vendor/bin/phpunit tests/Integration/CheckoutFlowTest.php
WP_MULTISITE=1 composer test     # run the suite as multisite
composer lint                    # phpcs (WordPress-Extra + Docs + PHPCompatibilityWP 8.1+)
vendor/bin/phpcbf                # auto-fix lint
composer test:js                 # node smoke test of assets/js/blocks.js
composer pot                     # regenerate languages/memberkin.pot
php bin/hook-docs.php            # regenerate docs/HOOKS.md (--check fails on undocumented hooks)
bin/build.sh                     # release zip in build/ (excludes .distignore paths, no-dev composer)
```

**Test database:** `tests/wp-tests-config.php` uses the MySQL database `membership_test` (override with `MEMBERKIN_TEST_DB_NAME`) and reads DB credentials from the site's `wp-config.php` (or `MEMBERKIN_TEST_DB_USER/PASSWORD/HOST`). The WP test suite drops and recreates all tables in it. Tests run with `Jobs::set_sync(true)` so Action Scheduler jobs execute inline, and use `tests/Support/TestGateway` / `ManualGateway` (registered only from the test bootstrap). Integration tests extend `Memberkin\Tests\TestCase`, which resets `Clock`, `Settings`, the object cache and the container between tests — use `Clock::freeze()` for time-dependent logic rather than real time.

## Architecture

Boot: `memberkin.php` checks requirements, loads Composer autoload + Action Scheduler, then `Core\Plugin::boot()` on `plugins_loaded` (priority 5). `Plugin` holds a lazy service `Container` and a `ModuleRegistry`; `memberkin()` returns the instance.

**Modules** (`src/Core/Module.php`): each feature is a `Module` subclass listed in `Plugin::module_classes()` (extensible via the `memberkin_module_classes` filter). A module declares `id`, `is_core`, `requires`, `migrations()`, `recurring_jobs()`, and wires all its hooks in `register()`, which only runs when the module is enabled. Disabled modules must register nothing. Optional-module state lives in the `memberkin_modules` option. `FoundationModule` registers the REST API, security guards, admin menu and ensures recurring jobs for all enabled modules.

**Layers** (in `src/`):
- `Domain/` — plain entities and value objects (`Money`-based pricing, `PriceSchedule`, `Period`, `Quote`, status constants). No WordPress calls; unit-testable.
- `Repository/` — the only place SQL lives, always via `$wpdb->prepare`. Tables are `{$wpdb->prefix}memberkin_*` (use `Core\Db::table_name()`).
- `Service/` — business logic and the **single write path per aggregate**: membership, subscription and order status changes go through their service, which validates the transition, persists with a conditional `UPDATE … WHERE status = :from`, records to the events table (`Core\Events::record`) and fires `memberkin_{object}_status_changed` / `memberkin_{object}_{status}` hooks. Don't update those tables directly elsewhere.
- `Gateway/` — `Contracts/Gateway` interface + `AbstractGateway` (HTTP, credentials, mode); Stripe and PayPal use small HTTP clients over `wp_remote_request()` — **no gateway SDKs**. Gateways register on `memberkin_register_gateways`. Webhooks: `WebhookController` verifies and stores the event (unique per gateway/mode/event id for idempotency), queues processing; `WebhookProcessor`/`WebhookDispatcher` map normalized events onto services.
- `Modules/*` — admin screens (`WP_List_Table`, Settings API, meta boxes) and hook wiring per feature; `Frontend/` — page controllers (checkout, account, login, levels); `Rest/` — `memberkin/v1` controllers; `Blocks/` — server-rendered blocks.

**Money:** integer minor units + 3-letter currency everywhere; arithmetic through `Core\Money`. One `Quote` powers the checkout summary, the order items and the amount charged.

**Concurrency / async:** side effects (webhooks, renewals, retries, emails) run as Action Scheduler jobs via `Core\Jobs` (group `memberkin`) and must be idempotent. Renewal and fulfilment take MySQL named locks via `Core\Lock::with()` and re-check status inside the lock. `Core\SafeMode` pauses renewals/emails when the site fingerprint changes (staging clones).

**Credentials:** gateway secrets can be overridden by constants named `MEMBERKIN_{GATEWAY}_{LIVE|TEST}_{KEY}` (see `AbstractGateway::credential_constant()`); `MEMBERKIN_GATEWAY_MODE` forces a mode; `MEMBERKIN_ENCRYPTION_KEY` for stored secrets (`Core\Crypto`).

**Schema changes:** add a `Core\Migrations\Migration` class and list it in `Installer::core_migrations()` (or a module's `migrations()`). Migrations are recorded by id in the `memberkin_migrations` option, run on upgrade/activation and per site on multisite, and must be idempotent (`dbDelta`).

**Templates:** `templates/*.php` are resolved by `Core\Templates::locate()` — child theme `memberkin/`, parent theme `memberkin/`, then the plugin — and rendered inside a closure (so template variables are not globals). Each template carries an `@version` header; bump it when changing an overridable template.

**Blocks:** `blocks/*/block.json` + a single plain-JS editor script `assets/js/blocks.js` using the global `wp.*` packages — there is no Node build step.

## Conventions

- Prefix everything `memberkin_` / `Memberkin\`; text domain `memberkin`; PSR-4 file names (phpcs filename rule disabled); long `array()` syntax as in WP core.
- Every `do_action`/`apply_filters` needs a docblock — `docs/HOOKS.md` is generated from them; regenerate it after adding or changing hooks.
- `docs/ARCHITECTURE.md` is the original design plan and describes much more than is implemented (many gateways/modules there are not in this codebase or belong to Pro). Treat the code as the source of truth.
- `bin/demo/seed.php` seeds PMPro/MemberPress demo data on a local dev site only.

## WordPress.org rules (the plugin is hosted there; see `docs/WPORG_REVIEW_CHECKLIST.md`)

- **No locked features.** Nothing built into this plugin may be hidden, disabled or limited until Pro (or a filter set by Pro) turns it on. If a feature is Pro-only, its code (UI included) lives in `../memberkin-pro`, which plugs in through generic hooks added here. Pro declares the minimum core version it needs (`MEMBERKIN_PRO_MIN_CORE_VERSION`); bump it when Pro starts relying on a new hook.
- **Input:** read request data through `Core\Input` (`Input::post()/get()` with a type, `Input::all_post()` for add-on fields), never pass raw `$_POST`/`$_GET` on. Passwords use `Input::PASSWORD`.
- **Output:** escape at the point of output. Helper-built HTML is printed with `wp_kses( $html, memberkin_allowed_html() )`; member-only content uses `memberkin_content_allowed_html()`. Don't add `phpcs:ignore` for `EscapeOutput`/`ValidatedSanitizedInput`.
- REST routes inline their capability check (`$this->can( Capabilities::X )` or a named method), so each `permission_callback` is visible at the route.
- Before a release, check the built zip with Plugin Check (0 errors, 0 warnings); `bin/build.sh` drops files listed in `.distignore`.
