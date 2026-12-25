# Quokka Setup architecture

Quokka 1.0.0 requires PHP 8.1 and WordPress 6.5. The main file declares the
plugin metadata and registers a namespace-scoped autoloader and lifecycle
callbacks. Bootstrap runs on `plugins_loaded` at priority 20. Translations
use the `quokka-setup` text domain and WordPress.org language packs. Distribution ZIPs
should use the directory `quokka-setup` so the plugin basename is
`quokka-setup/quokka-setup.php`.

## Extension API

An add-on uses its own PHP namespace and autoloader. It attaches callbacks from
its main plugin file or on `plugins_loaded` before priority 20, so Lite and
the add-on can load in either order. An add-on declaring a dependency in its
plugin header uses `Requires Plugins: quokka-setup`. Its extension callbacks
run when Lite is active.

| Hook | Kind | Callback input and timing |
| --- | --- | --- |
| `quokka_setup_register_modules` | Action | `ModuleRegistry $modules`, before schema construction and module startup. |
| `quokka_setup_settings_schema` | Filter | Array of additional definitions keyed by setting ID, once per bootstrap. |
| `quokka_setup_presets` | Filter | Array of add-on presets keyed by preset ID, evaluated on every call to `PresetRegistry::all()`. |
| `quokka_setup_admin_sections` | Filter | Array of additional admin section labels keyed by ID. Evaluated when rendering or saving a Quokka screen. |
| `quokka_setup_ready` | Action | `SettingsRepository $settings, PresetRegistry $presets`, after enabled modules register their hooks. Register for two accepted arguments. |

Each module implements `Quokka\Setup\ModuleInterface` in its own class. Its
`id()` returns a stable, vendor-prefixed ID such as `acme_editor`. Within
`quokka_setup_register_modules`, pass the instance to `$modules->register()`.
Registration returns false for invalid IDs, duplicate IDs and late calls.
Module constructors and `id()` run for disabled modules as well, so attach
WordPress hooks only inside `register_hooks()`. Defer translation calls to
`init` or later. For the example ID, the registry supplies the boolean
`module_acme_editor_enabled`, with a default of false. An authorized
add-on handler can enable it with `$settings->save()`. Enablement takes effect
on the next request and is resolved for the site that bootstrapped the request.

Setting and preset IDs begin with a lowercase letter and may contain
lowercase letters, digits and underscores. Use a vendor prefix for add-on IDs.
Each setting definition supplies a `type` and a matching `default`.

| Type | Accepted PHP values |
| --- | --- |
| `boolean` | Booleans |
| `integer` | Integers |
| `number` | Integers and finite floats |
| `string` | Strings |

The core owns `delete_on_uninstall`. The module registry owns the generated
enablement keys. `SettingsRepository::all()` returns registered settings
with defaults for absent or invalid values. `validate()` and `save()` return
`true` or `WP_Error`. A patch containing an unknown key or a type mismatch is
rejected as a whole. UI handlers own capability, nonce and input checks.

A preset implements `Quokka\Setup\PresetInterface` with an ID, label and
typed values. `PresetRegistry::built_ins()` returns the four fixed Lite
presets as objects. `PresetRegistry::all()` returns labeled settings patches
for those presets and validated add-on presets. The `quokka_setup_presets`
filter accepts interface instances or the original `label` and `values`
arrays. Add-on IDs must match the registry key and cannot replace a built-in. Uninstall consent must
come from an explicit site preference and is excluded from presets. Evaluate
presets at `init` or later if the labels use translations. The registry
performs no writes. A consumer can apply a selected patch through
`SettingsRepository::save()` after authorization.

## Storage and upgrades

The WordPress Options API stores one small autoloaded option per site,
`quokka_setup_settings`, with integer `schema_version` and array `values`.
Defaults live in the schema. WordPress option caching handles repeated reads.
A save merges a patch into the existing record and preserves unregistered
keys, including settings for an inactive add-on.

Schema 1 wraps legacy flat settings. Reads apply that migration in memory.
Admin requests and saves persist the upgrade when needed. Unrecognized
formats and newer schema versions are preserved and writes return an error.
When changing the format, add an explicit migration from the prior version
and retain earlier migration steps. Add-ons can evolve their own settings
through the repository while the core schema version tracks the storage
format.

Single-site activation initializes a record if absent. Network activation
uses defaults for each site until its first save, including newly created
sites. Deactivation retains the record. During uninstall, the plugin checks
the stored boolean consent on each site, in batches on Multisite, and removes
the option only where consent is true. Add-ons should manage their own
separately stored data and lifecycle.

## Settings screens

Pass an optional metadata callback as the second argument to
`$modules->register()` to give a module an admin card. The callback is evaluated
after `init` on Quokka admin requests, so labels can use translations. A module
registered with the original one-argument call continues to run normally and
can appear in the Overview when enabled.

```php
$modules->register(
	$module,
	static function () {
		return array(
			'section'     => 'performance',
			'label'       => __( 'Example feature', 'example-addon' ),
			'description' => __( 'Describe the effect of enabling this feature.', 'example-addon' ),
			'warning'     => __( 'Describe a change the administrator should review.', 'example-addon' ),
			'fields'      => array(
				'example_limit' => array(
					'label'       => __( 'Limit', 'example-addon' ),
					'description' => __( 'Optional help for this field.', 'example-addon' ),
				),
			),
			'conflicts'   => array(
				'other-plugin/other-plugin.php' => __( 'Describe the overlap with Other Plugin.', 'example-addon' ),
			),
		);
	}
);
```

Metadata requires a label and a section ID. Use a built-in section other than
`overview`, or register an ID and translated label through
`quokka_setup_admin_sections`. Add-on section IDs may also contain hyphens.
The remaining metadata is optional. Field keys refer to registered schema
definitions, which determine the input type. A setting appears once per
section. Conflict messages appear when WordPress reports the declared plugin
as active for the current site or network. They inform the administrator
before saving.

The settings form uses the WordPress Settings API with `manage_options`. It
converts submitted controls to typed values and merges only the fields allowed
for the submitted section. Native PHP templates, scoped CSS and vanilla
JavaScript run on the Quokka settings screen. The core uses no frontend assets,
additional tables or external services.

## URL modules

The four URL modules have independent enable switches and default to disabled.
Slug transliteration runs on generated post slugs and new category and tag
slugs. A compatible custom post type is publicly viewable and exposes rewrite
support. WordPress sanitizes and uniquifies the results. Editor samples use
the same table. Media name transliteration runs before WordPress handles
uploads and sideloads, so it uses the native filename collision logic.

The filter `quokka_setup_transliteration_tables` receives the maps, the site
locale and the usage context (`slug` or `filename`). The default maps are
`common`, `ukrainian`, `initial` (Ukrainian word beginnings), `bg` and `be`.
The Ukrainian mapping follows the
[Ukrainian Cabinet of Ministers table](https://www.kmu.gov.ua/npas/243262567).
The site locale selects a default, and distinctive Ukrainian letters can
select the Ukrainian mapping on sites using another locale. Filters can
supply other locale-specific maps or override characters.

Category routing retains native rewrite rules and recognizes exact shortened
category paths where native singular content and reserved routes do not
claim them. Links and legacy redirects share the availability check. The
admin scans up to 50 categories for example conflicts, and runtime routing
checks each path it uses. An enabled Yoast or Rank Math category-base feature
takes precedence. Changing the module setting leaves the core rewrite rules in place and invalidates supported SEO caches. Turning the module off restores links from the original
WordPress category base, which is retained in storage.

The permalink tool previews WordPress's standard formats using a sample post.
Its separate authenticated form requires an allow-listed format, a valid
nonce and explicit confirmation. It calls WordPress's permalink and rewrite
APIs only when a confirmed selection differs from the stored value. Disabling
this tool does not revert a confirmed site-wide permalink change.

Run the URL integration tests after activating Quokka on a disposable
WordPress installation configured as `local` or `development`:

```sh
QUOKKA_DISPOSABLE_SITE=1 php tests/urls.php /path/to/test-site/wp-load.php
```

The tests create and remove temporary posts, terms and a filename fixture.
Run them with the URL modules initially disabled. An active WooCommerce
installation adds product and product category checks.

## Performance and Cleanup modules

Each module has its own enable switch and starts disabled. Nested controls
are editable only while their module switch is on. Turning a module off keeps
its saved preferences and skips applying its settings.

| Module | Runtime behavior |
| --- | --- |
| Disable Emoji Scripts | Removes registered core emoji compatibility callbacks for scripts, styles, resource hints and feed/email conversion. Unicode characters remain in content. |
| Disable Gravatar | Substitutes a transparent local WordPress image in the standard avatar pipeline. An explicit non-Gravatar avatar provider can still supply its image. |
| Disable oEmbed | Removes discovery tags. A separate switch removes the frontend host script, which can affect sizing or link handling of existing WordPress embeds. Embed rendering and REST routes stay enabled. |
| Limit Post Revisions | Uses WordPress's retention hooks. Enabling or changing the limit records the latest existing revision ID in the settings record. Core considers only newer regular revisions for pruning, and autosaves are excluded from that count. A limit of zero stops regular revisions and may hide the revision panel while active. |
| Disable Frontend Dashicons | Dequeues the registered style for guests when no queued stylesheet depends on it. Themes that use the font without declaring a dependency can return true from `quokka_setup_keep_frontend_dashicons`. |
| Clean HTML Head | Removes only selected, registered HTML tags. Legacy callbacks appear as an option only when registered. The REST API and HTTP discovery headers stay available. |
| Dashboard Cleanup | Hides selected widgets and the welcome panel on the site Dashboard. Screen Options and Network Dashboard settings are retained. |
| Disable RSS | Native RSS, RDF, Atom and comment feeds return HTTP 410 Gone. Core HTML feed discovery links are removed. |
| Disable Comments | Closes public discussions and rejects new ordinary comments. Existing discussions remain visible and manageable. The Gutenberg editor keeps its native notes behavior. |
| Disable Pingbacks | Closes native incoming pingbacks and trackbacks and blocks their outgoing delivery. Other XML-RPC methods and enclosure processing stay available. |
| Disable XML-RPC | Turns off XML-RPC authentication and clears the standard WordPress method registry. The endpoint can still return protocol responses and errors. Jetpack and external publishing clients may depend on these methods. |

After activating Quokka on a disposable local or development installation,
run the Performance and Cleanup integration suite with all modules initially
disabled:

```sh
QUOKKA_DISPOSABLE_SITE=1 php tests/performance-cleanup.php /path/to/test-site/wp-load.php
```

## Quick Setup wizard

Settings > Quokka Setup opens the wizard. Lite offers Blog, Business Website,
Portfolio and Custom. Custom starts with no recommendations. All settings
start unselected on a repeat run after a write has been attempted. On the
initial run, safe recommendations are preselected only for settings without
explicitly saved values. Category URL changes and disabling comments, feeds
or XML-RPC require individual selection. Demo content cleanup and permalink
structure edits use their dedicated screens.

`QuickSetup::plan()` validates selections against the wizard catalog,
normalizes input and records the current and proposed value for each setting.
The WordPress admin controller holds the review in a site- and user-scoped
transient for up to one hour. It checks capability, a review-specific nonce
and explicit confirmation before consuming the review. It uses a redirect to
show the results without resubmitting the form.

`QuickSetup::apply()` applies individual changes and verifies the resulting
options. A setting changed since review is skipped with an error if its new
value differs from the confirmed target. An unchanged setting is reported
separately. An error on one setting does not prevent processing the remaining
settings.

The non-autoloaded site option `quokka_setup_quick_history` keeps the most
recent captured original and intended values per setting, saved before each
write attempt. An entry does not establish that the write succeeded. When
using this data for rollback, verify that the current value still matches the
recorded target and get explicit confirmation before restoring the recorded
original through a new plan. Uninstall removes this data where the site has
opted in to removing Quokka settings.

Pro can implement `PresetInterface`, register its settings and modules
through the existing hooks and consume the extended registry in its own
screen. Lite's wizard uses the fixed catalog. An add-on can use the
`QuickSetup` plan and apply methods for the existing catalog when it owns
the authorized review and confirmation flow. Other Pro settings use the
validated repository and their own authorized UI.

## Daily tools

- **Duplicate Content** adds a POST action in the Posts and Pages lists. The
  source must be readable and editable, and the current user must be allowed
  to create that post type. The copy is a draft owned by the current user.
  The module reuses permitted taxonomy relationships and the existing
  featured image. It copies a valid page template and editable, public
  registered REST metadata by default. Use
  `quokka_setup_duplicate_meta_keys` to adjust the allowlist. Edit locks,
  old slugs, revisions and discussion threads are outside the copy.
- **Image Upload Limit** resizes new JPEG, static PNG and static WebP images
  through the WordPress image editor before attachment metadata is generated.
  It runs for authenticated uploaders with `upload_files` after the native
  upload handler has checked the request.
  PNG and WebP animation headers are checked before decoding. GIF and other
  formats, images with unavailable editors, and existing attachments are
  left unchanged by this module. WordPress reports upload success, the new
  dimensions and any resizing error through its normal upload flow.
- **Demo Content Cleanup** compares the stock post, sample page and
  installation comment against their complete contents and other installer
  markers. The tab previews candidates and requires selections and explicit
  confirmation. The handler checks again before trashing. A post with user
  discussion or a page in active site configuration is protected. Select the
  stock comment along with its post if both are present. The tool is
  unavailable when WordPress Trash is disabled. Customized installer
  templates and some migrated examples will remain outside the preview.
- **General Settings** writes only the standard WordPress site title, tagline,
  timezone and date/time options, and `WPLANG`. English and installed site
  packages can be selected without downloading translations.

Run the setup-tools suite on a **fresh disposable** installation with the
standard sample content and Quokka active. The suite moves the disposable
installation's confirmed examples into its Trash:

```sh
QUOKKA_DISPOSABLE_SITE=1 php tests/setup-tools.php /path/to/test-site/wp-load.php
```
