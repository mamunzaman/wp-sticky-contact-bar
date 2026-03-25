=== MM Sticky Contact Bar ===
Contributors: mamunzaman
Tags: contact, click-to-call, sticky, call button
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create and manage sticky contact entries with per-page assignment and configurable behavior.

== Description ==

MM Sticky Contact Bar lets you create Sticky Contact entries in the WordPress admin and assign each entry to specific pages (one Sticky Contact per page).

Features:

* Sticky Contact custom post type (admin-managed)
* Per-page assignment (each page can only be assigned to one entry)
* Behavior controls: sticky enabled, auto scroll hide, close button
* Placement controls: left/right, horizontal/vertical offsets
* Design control: per-corner border radius

== Installation ==

1. Upload the `mm-plg-sticky-contact` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **Sticky Contacts** in the admin menu.
4. Create a Sticky Contact and assign it to pages.

== Frequently Asked Questions ==

= Does this plugin delete my data when deactivated? =

No. Deactivation does not delete any data.

= Does this plugin delete my data when uninstalled? =

By default, no. You can opt-in to data removal by defining `MM_PLG_STICKY_CONTACT_DELETE_DATA_ON_UNINSTALL` as `true` before uninstalling.

== Screenshots ==

1. Sticky Contact edit screen (admin UI).
2. Page assignment selector.

== Changelog ==

= 1.0.0 =
* Initial release.

