=== Quokka — Quick Setup & Cleanup ===
Contributors: multara
Tags: setup, performance, cleanup, permalinks, dashboard
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Set up WordPress with editable presets and opt-in tools for URLs, performance, cleanup, and everyday editing.

== Description ==

Quokka guides you through three steps. Pick Blog, Business Website, Portfolio, or Custom. Review and edit the suggested settings. Confirm the selected changes and see a result for each one.

You can run Quick Setup again from Settings > Quokka Setup. The wizard keeps existing choices unless you select a change. Settings that can affect public URLs or integrations require individual selection and confirmation.

= Features =

* Quick Setup with four built-in website types, editable settings, and per-setting results.
* URLs with Cyrillic transliteration for generated slugs and new media filenames, optional category base removal, and a permalink preview.
* Performance controls for emoji scripts, Gravatar, oEmbed discovery and host scripts, post revisions, and guest Dashicons.
* Cleanup controls for HTML head tags, dashboard widgets, RSS, comments, pingbacks, and XML-RPC.
* Utilities for post and page draft duplication, resizing supported new uploads, and reviewing stock demo content before moving it to Trash.
* General Settings for the site title, tagline, timezone, date and time formats, and installed site language.

== Installation ==

1. Open Plugins > Add New in WordPress. Search for Quokka or choose Upload Plugin to install the distribution ZIP.
2. Activate Quokka.
3. Open Settings > Quokka Setup.
4. Choose a website type, review your selections, and confirm the changes.

For manual installation, extract the ZIP and upload the quokka-setup folder to wp-content/plugins.

== Frequently Asked Questions ==

= Can I run Quick Setup again on an existing site? =

Yes. Review the current values and select only the settings you want to change. The recommendations leave existing URLs, demo content, and discussion settings alone by default.

= What happens when I deactivate or delete Quokka? =

Deactivation stops the modules and keeps their settings. Before deleting the plugin, enable the removal option in Cleanup if you want Quokka to remove its saved settings. Committed WordPress changes, such as site identity and permalinks, remain in WordPress when you deactivate or delete Quokka. Demo items moved to Trash can be restored while they are still there. WordPress keeps the original image when it creates a scaled attachment copy. Scaled copies stay attached after deactivation. Revisions already pruned by WordPress stay deleted.

= Does Quokka support Multisite? =

Quokka can be activated for the network or on individual sites. Settings, Quick Setup, and uninstall preferences belong to each site. Site administrators manage their own settings with the manage_options capability. There is no network-wide bulk configuration screen. Runtime modules use the site that initialized the request.

= Does Quokka contact external services or collect telemetry? =

Quokka stores its settings locally and does not send telemetry or make its own external HTTP requests.

== Changelog ==

= 1.0.0 =
* Released the three-step Quick Setup wizard and its companion settings and utility modules.
* Hardened the authenticated write forms and removed unnecessary category rewrite invalidation.
* Added the translation template and documented compatibility and lifecycle behavior.
