# Quokka 1.0.0 release audit

Tests used disposable WordPress installations with MariaDB 10.4.28. The production site was outside the test environment. The compatibility matrix uses the declared minimum and the current release shown by the official archive. [WordPress release archive](https://wordpress.org/download/releases/)

## Compatibility

| WordPress | PHP | URLs | Performance and Cleanup | Setup Tools |
| --- | --- | ---: | ---: | ---: |
| 6.5 | 8.1.2 | 27 passed | 43 passed | 35 passed |
| 7.2 | 8.2.4 | 27 passed | 43 passed | Not run |
| 7.2 | 8.3.21 | 27 passed | 43 passed | Not run in this matrix |
| 7.2 | 8.4.7 | 27 passed | 43 passed | 35 passed |

- **Editors.** Gutenberg REST publication and explicit slug preservation passed. The sample permalink passed with Classic Editor 1.7.0 active. Full browser editing sessions, a standalone Gutenberg plugin, and cross-browser rendering were outside the run.
- **WooCommerce 11.3.2.** Product slugs transliterated and product categories retained their WooCommerce namespace. Checkout, orders, and payments were outside scope.
- **Yoast SEO 29.1.** With its category-base option active, Yoast generated short category URLs. Quokka recognized it as the owner and deferred link filtering and request routing.
- **Rank Math 1.0.284 and 1.0.285.** Confirmed fallback routing on both releases when their saved category-base setting was enabled but the runtime handler did not initialize. Delegation to a live Rank Math category handler remains unverified.
- **Permalinks.** Verified category routing with post-name, month-and-name, index-based, and Plain structures. The native write form successfully applied confirmed post-name, day-and-name, Numeric, and Plain choices. Direct Apache and IIS configuration writes and server-specific Nginx behavior were outside the run.
- **Multisite.** Verified network activation and deactivation, defaults on a new child site, settings isolation, and selective uninstall across a two-site subdirectory network. Runtime modules use the site that bootstrapped the request. Subdomain networks, persistent object caches, and SEO integration during network deactivation were outside the run.
- **PHP.** Lint passed for 50 PHP source files on all four listed runtimes, including the compatibility test files. PHP 8.5 and later were unavailable.

## Security and data integrity

- Reviewed the native Settings API and every Quokka admin write endpoint for request method, capability and object-level authorization, nonce handling, input types and allowlists, and output escaping. Quokka uses native WordPress APIs for option, content, taxonomy, metadata, and upload operations. The runtime source contains no direct SQL string construction.
- Passed 42 HTTP assertions covering first use and rerun, confirmation, repeated submission, missing and incorrect nonce values, incorrect nonce shape, malformed input, rejected GET and AJAX writes, unauthenticated requests, a subscriber with a valid nonce, allowlisted parameters, escaped preview output, and the three-state module selector. The selector checks covered keeping the current value, explicitly disabling a module after confirmation, and rejecting non-module fields. The Dashboard Cleanup checks covered the nested choices in review, actual widget hiding, editing a review, and retaining widget preferences across disabling and reenabling the module. A DOM test also verified visibility and submission with both initially enabled and disabled states. Five additional assertions exercised the native Settings API and the permalink tool.
- Simulated an option-write failure and confirmed that the wizard reported the individual failed action while applying a separate valid change. Verified rejection of a stale review and preservation of the original posts, comments, native URLs, discussion settings, and disruptive settings that the user left unselected. The block theme separately initialized its navigation post during the frontend check.
- Ran with `WP_DEBUG` enabled. The completed checks produced no Quokka diagnostics. Separate logs showed core warnings while the HTTP fixture blocked update or translation requests, plus WooCommerce's own table initialization and early translation notices on activation. Independent penetration testing was outside the audit scope.

## Performance

- The tested frontend route used 10 WordPress database queries with Quokka enabled and 10 with it disabled. No query in the enabled run was attributed to Quokka in the recorded call stacks. The result applies to the tested fixture and route.
- HTTP checks showed Quokka's CSS and JavaScript only on the Quokka admin screen. The source review found no plugin-origin outbound HTTP, loopback, or AJAX client. Instrumentation found no outbound calls originating in Quokka during the tested frontend and admin requests.
- Verified disabled modules leave their feature handlers unregistered. Category-base toggles retained cached core rewrite rules. The explicit native permalink tool refreshed WordPress rewrites only after a confirmed change.

## Lifecycle

- Verified activation, deactivation, reactivation, and uninstall with and without consent. On Multisite, only sites that opted in had their settings and Quick Setup history removed. The tests also verified preservation of native site URLs.
- Installed the final ZIP with the WordPress upgrader over an existing installation containing a legacy flat settings record. Verified migration to the current schema and retention of unrecognized add-on values. A separate test verified that an unknown newer schema is kept and rejects a write. The upgrade fixture used legacy settings. A historical release ZIP was outside the run.
- Disabling an opt-in module removes its hooks on the next request. The URL tests confirmed that disabling short category paths restores native links. Quick Setup stores prior values where supported. The setup-tools tests confirmed demo content moves to the WordPress Trash. Native settings, resized uploads, and revisions already pruned have the persistence behavior described in the readme.

## WordPress.org and production package

- Reviewed the published guidance on licensing, readable source, tracking and external services, dependencies, trademarks, and stable releases. The release name removes the WordPress mark. Directory approval and slug assignment remain pending. [Detailed Plugin Guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/)
- **Plugin Check 2.2.0:** no findings on the staged production files or on the plugin installed from the ZIP. The WP-CLI run loaded the documented `plugin-check/cli.php` runtime bootstrap. [Plugin Check](https://wordpress.org/plugins/plugin-check/)
- **PHPCS 3.13.2 / WordPress Coding Standards:** zero source-code violations. The installed ruleset separately reported a deprecated sniff. JavaScript syntax passed `node --check`. [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/)
- Generated `languages/quokka-setup.pot` with WP-CLI and verified format strings with `msgfmt --check-format`. The slug and text domain are `quokka-setup`. Two explicitly annotated core-domain lookups preserve WordPress's localized slugs.
- Verified the package's GPL-2.0-or-later declaration and included license text. Packaged PHP, CSS, JavaScript, templates, and translation data ship in readable form. The runtime uses WordPress assets and contains no vendored libraries or bundled third-party artwork. Demo content matching uses core installer text under a compatible license.
- The ZIP integrity test passed. The archive contains 53 production files under `quokka-setup/`. Tests, developer notes, local configuration, caches, and development dependencies are excluded. Lite includes fixed presets and extension hooks. It has no preset authoring, import/export, mass plugin installation, site sync, or cloud services.
- The plugin header, runtime constant, stable tag, and POT identify release `1.0.0`. The readme contains the directory description, feature list, instructions, and FAQ. [Plugin readme requirements](https://developer.wordpress.org/plugins/wordpress-org/how-your-readme-txt-works/)

## Reproduction

Use a fresh disposable installation configured as local or development. The setup-tools suite moves stock examples to Trash.

```sh
QUOKKA_DISPOSABLE_SITE=1 php tests/urls.php /path/to/test-site/wp-load.php
QUOKKA_DISPOSABLE_SITE=1 php tests/performance-cleanup.php /path/to/test-site/wp-load.php
QUOKKA_DISPOSABLE_SITE=1 php tests/setup-tools.php /path/to/test-site/wp-load.php
phpcs --standard=WordPress --extensions=php .
find . -name '*.php' -print0 | xargs -0 -n1 php -l
node --check assets/admin.js
```

Install the production ZIP and Plugin Check on the test site.

```sh
wp plugin check quokka-setup --require=./wp-content/plugins/plugin-check/cli.php
msgfmt --check-format -o /tmp/quokka-catalog-check.mo languages/quokka-setup.pot
```
