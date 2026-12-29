# WordPress.org review — issue checklist

Based on the plugin review email (2026-11) and a pass over the code of 1.0.0. Fixed in **Memberkin 1.0.0** (resubmitted under the same version) and **Memberkin Pro 0.1.1**.

Legend: 🔴 the reviewer named it · 🟠 found in the audit, same category · 🟢 checked, no change needed

Result on the built zip (`bin/build.sh`): Plugin Check static checks report **0 errors, 0 warnings**. phpcs run with `--ignore-annotations` reports 0 `EscapeOutput` and 0 `ValidatedSanitizedInput` issues (85 suppressions removed).

---

## 1. Trialware / locked features (Guideline 5)

- [x] 🔴 **Custom post types**: `AccessService::restrictable_post_types()` now defaults to every public post type except `attachment`, and `restrictable_taxonomies()` to every public taxonomy except `post_format`. Pro's duplicate filters were removed.
- [x] 🟠 **Drip delays**: the free meta box and term fields have an "Available after N days of membership" field per level. `[memberkin_restrict delay="N"]` and the Members content block's `delay` attribute, with its editor control, are also free now. Pro's `DelayedAccess` keeps only the "Coming soon" block.
- [x] 🟠 **Tax-class field**: removed from the free level form, along with `LevelsScreen::tax_classes()`. Pro's Tax module prints the field through `memberkin_level_form` and owns `TaxModule::tax_classes()`.
- [x] 🟠 **VAT number field**: removed from the free checkout template. The template fires a new `memberkin_checkout_billing_fields` action, which Pro's Tax module uses to print the field in EU VAT mode.
- [x] 🟠 **readme.txt**: the Pro section lists only features whose code is not in this plugin, and the free feature list now names custom post types, taxonomies and drip.
- [x] 🟠 **Pro checked**: Pro tests updated, and a new `TaxFieldsTest` covers the moved fields. Pro's `MEMBERKIN_PRO_MIN_CORE_VERSION` stays 1.0.0.
- [x] 🟢 Hooks with no feature code behind them in free (e.g. `memberkin_access_path_restrictions`) are fine. There are no license checks, trials or limits.

## 2. Admin upsells (Guideline 11)

- [x] 🟢 The only prompt is the "Upgrade to Pro" link on the Plugins screen, hidden when Pro is active. The only admin notice is the functional safe-mode notice.

## 3. Input sanitization

New `Core\Input`: typed, unslashed and sanitized reads (`text`, `textarea`, `html`, `url`, `key`, `int`, `email`, `bool`, `password`) and `Input::all_post()` for forms with add-on fields. No raw `$_POST`/`$_GET` is passed on anywhere.

- [x] 🔴 `AccountController` profile form uses `Input::all_post()`. Passwords are kept as typed and are not passed to the validate/updated hooks.
- [x] 🔴 `CouponsScreen` save uses `Input::all_post()`.
- [x] 🔴 `CheckoutController` submit: the sanitized form data goes to `resolve_choices()`, `memberkin_extra` and the `memberkin_checkout_input` filter. Only the password is read as typed.
- [x] 🔴 `LevelsScreen` save goes through `posted_level()`: plain text by default, with HTML and URL fields (including Pro's meta fields) sanitized with their own sanitizers.
- [x] 🟠 The level group save, the checkout display, REST `/quote` `choices`, the `memberkin_form_blocked` data, the settings and module forms (sanitized by field type, see `SettingsFields::input_type()`), and the offsite return parameters.
- [x] 🟠 Raw comparisons: `LoginController` (`password`), `CouponsScreen` (`view`), `MembersScreen` bulk (`page`, `action`), `ContentMetaBox` bulk edit.
- [x] 🟠 `Flash::keep_input()` drops nonces and password fields. Callers pass sanitized arrays.
- [x] 🟠 `memberkin_settings_saved` now passes the sanitized saved values instead of the raw POST.

## 4. Nonces and capabilities

- [x] 🟢 Every admin handler checks a nonce and a capability.
- [x] 🟠 Bulk edit in the access meta box now verifies core's `bulk-posts` nonce before reading any field.

## 5. Output escaping

- [x] 🟠 Every helper-built fragment (badges, dates, money, action buttons, nonce fields, field errors, gateway fields, nested templates) is printed through `wp_kses( …, memberkin_allowed_html() )`. That list is the `post` tags plus forms, inputs and data/ARIA attributes, and can be filtered with `memberkin_allowed_html`.
- [x] 🔴 `[memberkin_restrict]` content is returned through `wp_kses( …, memberkin_content_allowed_html() )`. That list also allows iframes and media so embeds keep working, and can be filtered with `memberkin_content_allowed_html`.
- [x] 🔴 The Members content block's inner content gets the same filter.

## 6. REST API permissions

- [x] 🔴 `GET /members/{id}`: returns 404 for users with no membership, subscription or order, unless the caller has core `list_users` (administrators; the Membership Manager role has it by design).
- [x] 🔴 `GET /access/check`: callers without `memberkin_view_members` get 404 for posts that are not publicly viewable and that they cannot `read_post`.
- [x] 🟠 Each route's `permission_callback` now names its capability inline (`$this->can( Capabilities::X )`), and `/me/*` uses a named `logged_in()` method.

## 7. Libraries

- [x] 🔴 Action Scheduler 3.9.3 → **4.2.0** (`^4.2`). AS 4.2 requires WordPress 6.9, so both plugins now require **WordPress 6.9**. The 4.0 change (unique actions take args into account) fixes a latent bug where a second pending webhook job could be skipped.
- [x] `bin/build.sh` also removes `AGENTS.md`/`CLAUDE.md` from vendor, and `.distignore` excludes the root `CLAUDE.md`/`AGENTS.md`.

## 8. Before resubmitting

- [x] `composer lint` is clean for both plugins.
- [x] `composer test`: free 151 tests (single site and multisite), Pro 183 tests (single site and multisite), and `composer test:js`.
- [x] Plugin Check on `build/memberkin/`: 0 errors, 0 warnings.
- [x] Version kept at 1.0.0 (Pro 0.1.1), `docs/HOOKS.md` and `languages/memberkin.pot` regenerated.
- [ ] Upload `build/memberkin-1.0.0.zip` and reply to the reviewer (draft below).

### Reply draft

> Thank you for the review. In the updated 1.0.0 upload:
> - Trialware: content restriction now covers all public post types and taxonomies by default, and drip delays (meta box, shortcode and block) are part of the free plugin. Fields that only the add-on used (tax class, VAT number) were moved into the add-on. The readme's add-on section lists only features that are not in this plugin.
> - Sanitization: all request data is read through one helper that sanitizes each field by type. No raw `$_POST`/`$_GET` is passed to functions, filters or transients.
> - Escaping: all output is escaped where it is printed. The `[memberkin_restrict]` shortcode and the Members content block filter their content with `wp_kses()`.
> - REST: `/members/{id}` only returns members unless the user has `list_users`. `/access/check` no longer reveals private or draft posts.
> - Action Scheduler updated to 4.2.0.
> - Plugin Check reports no errors or warnings.

---

## 9. Second review (2026-12): problems on activation

- [x] 🔴 **wp-admin blocked for existing subscribers**: "Keep members out of wp-admin" and "Hide the admin bar for members" are now **off by default**. When blocking is turned on, it does nothing until a published Account page is set, and `profile.php` is never blocked.
- [x] 🟠 **Login redirect**: without a published Account page (or a configured redirect), members keep the WordPress default instead of being sent to the home page. A requested `profile.php` is honoured.
- [x] 🟠 **Admin CSS/JS**: no longer loaded on the Dashboard, Profile and Edit User screens. On the post and term editors they load only for users with `memberkin_manage_rules`. Add-ons can add a screen with `memberkin_admin_asset_screens` (Pro does for its dashboard widget).
- [x] 🟢 Built zip activated on a clean WordPress 7.2 / PHP 8.4 with `WP_DEBUG`: no plugin errors, warnings, notices or unexpected output; tables created; the only external requests are WordPress's own update checks.
- [x] 🟢 PHP, WordPress and sodium requirements are checked at load, with an admin notice.

### Reply draft

> Thank you for the review. In the updated upload:
> - Activating the plugin no longer changes access to wp-admin. Keeping members out of wp-admin and hiding the admin bar are now opt-in settings, off by default.
> - When an administrator turns the wp-admin setting on, it only takes effect once a published Account page is configured, and users can always reach their WordPress profile page.
> - The login redirect also leaves the WordPress default in place until an Account page or a redirect is configured.
> - The plugin's admin styles and scripts load only on its own pages, and on the post and term editors for users who manage access rules.
> - We activated the plugin on a clean WordPress installation with WP_DEBUG enabled: no errors, warnings, notices or unexpected output, all tables are created, and the plugin contacts no external server.
