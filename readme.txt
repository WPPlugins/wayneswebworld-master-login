=== Wayne's Web World Master Login ===
Contributors: wayneoz
Tags: login, limit login attempts, brute force, custom login, maintenance mode
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.3.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Brand your login page and stop password-guessing bots – with lockouts you can never get stuck behind yourself.

== Description ==

Most "limit login attempts" plugins have the same problem: one day they lock **you** out of your own website. Your internet provider changes your IP after a power cut, you mistype your password a few times, and now you're digging through cPanel to rename plugin folders.

Master Login was built to fix exactly that. It blocks bots from the login page, but always gives the real site owner a way back in.

= Lockouts you can't get stuck behind =

* Locks an IP out of the login page after a set number of failed attempts, for a set time (default: 5 attempts, 15 minutes).
* Only the login page is blocked – visitors can still use the rest of your website.
* **Email me an unlock link** – the lockout page has a button that emails a one-time unlock link to the site's alert address only. Open it, press Confirm, and you're back in. It can also add your new IP to the whitelist automatically.
* The unlock link needs a button press, so email virus scanners that pre-open links can't use it up.
* IP whitelist that always wins – single addresses or whole ranges (e.g. 203.0.113.0/24), with notes.
* Emergency switch: add `define( 'WWWML_DISABLE_LOCKOUT', true );` to wp-config.php.
* One generic "incorrect login" message, so attackers can't find out which usernames exist.
* Counts and blocks login attempts through the login page, XML-RPC and the REST API (application passwords).
* Works behind Cloudflare and other proxies.

= Your own login page design =

* Background, form, text, accent and button colours
* Your logo, a subtitle and a notice banner, with fonts and sizes
* Live preview while you edit
* Option to hide the "Lost your password?" link

= Alerts and activity log =

* Email alerts for lockouts and (optionally) every successful login
* Private activity log of the latest 100 events – stored in the database, never in a public file
* See and unblock locked-out IPs with one click

= Maintenance mode =

* Custom maintenance screen in your login page colours
* Sends a 503 status, so search engines wait instead of dropping your pages
* Choose who can still see the site (administrators, editors or any logged-in user)
* Admin bar reminder while it's on

= Master Login Pro (optional) =

Everything above is free and stays free. If you want more, the separate **Master Login Pro** add-on adds an authenticator-app unlock code, trusted devices, a custom login address, escalating lockouts and bans, XML-RPC and username-discovery blocking, a full searchable security log with CSV export, daily or weekly security reports, an active sessions screen and scheduled maintenance with a client preview link. [Learn more about Master Login Pro](https://wayneswebworld.com.au/shop/master-login-pro/).

== Installation ==

1. In your WordPress admin go to **Plugins → Add New**, search for "Wayne's Web World Master Login", then click **Install Now** and **Activate**.
2. Go to **Master Login** in the admin menu.
3. Under Security, click **Add my IP** to whitelist yourself, and check the alert email address.
4. Design your login page and click **Save Settings**.

If you use another login-limiting plugin, deactivate it so the two don't block each other.

== Frequently Asked Questions ==

= I'm locked out. What do I do? =

On the "Login temporarily locked" page, click **Email me an unlock link**, open the link from your email and press **Confirm unlock**. If your site's email isn't working, add `define( 'WWWML_DISABLE_LOCKOUT', true );` to wp-config.php (through your host's File Manager or FTP), log in, fix the whitelist, then remove the line again.

= Who receives the unlock link? Can an attacker use it? =

The link only ever goes to the site's alert address (or the admin email if none is set) – never to the person who pressed the button. Requests are rate-limited, links work once and expire after 30 minutes.

= My IP keeps changing. =

Tick "add my new IP to the whitelist" (on by default) and use the emailed unlock link when it happens, or whitelist your internet provider's range, e.g. 203.0.113.0/24.

= My site is behind Cloudflare. =

Set **Visitor IP source** to Cloudflare under Security. Otherwise every visitor appears to come from Cloudflare's IP address.

= Does it show a credit or link on my site? =

Not unless you want it to. There's an optional "Secured by Master Login" credit under Branding, which is off by default.

= Does the plugin contact any outside services? =

No. Everything stays on your own website. The only links to wayneswebworld.com.au are the optional credit and the Pro information on the plugin's own settings screen.

= How do I turn maintenance mode off if I can't get into wp-admin? =

Add `define( 'WWWML_DISABLE_MAINTENANCE', true );` to wp-config.php.

== Privacy ==

To protect your login page, Master Login stores the IP addresses and usernames used in login attempts, in your own WordPress database. The activity log keeps the latest 100 events; lockouts are removed when they expire. Alert emails containing this information are sent only to the address set in the plugin. Nothing is sent to the plugin author or any other service. Deleting the plugin from the Plugins screen removes all of its data.

== Screenshots ==

1. Settings screen with the live login page preview.
2. Security settings – lockouts, whitelist and the emailed unlock link.
3. The "Login temporarily locked" page with the "Email me an unlock link" button.
4. Activity log and locked-out IPs.

== Changelog ==

= 3.3.4 =
* Fixed: some server malware scanners (e.g. Imunify360) wrongly flagged plugin files because of the web links written into the code, and "cleaned" them, which broke the site. Links now come from the plugin header instead.

= 3.3.3 =
* Changed: lockouts can now be set from 1 minute up to 30 days (was 24 hours).
* Changed: the "Learn about Master Login Pro" link now goes straight to the Master Login Pro page.

= 3.3.2 =
* New look for the settings screen: a clean, light design that matches the rest of WordPress, with high-contrast text and buttons that are easy to read. Your login page design is not affected.
* Fixed: some buttons (e.g. "Send test alert", "Unblock", "Select / Upload Logo") were dark blue on a dark background and hard to see.
* Improved: setting descriptions are larger and darker.

= 3.3.1 =
* Fixed: the Activity Log and Locked-Out IPs tables could show white rows and a white header with pale, hard-to-read text on newer WordPress versions.

= 3.3.0 =
* Changed: the "Secured by" credit on the login, lockout and maintenance pages is now optional and off by default (turn it on under Branding → Credit link).
* New: short "Master Login Pro" information box on the settings screen and a link on the Plugins page (hidden when Pro is installed).
* Improved: all page styles now load through the WordPress styles API.
* Improved: the "lockouts are switched off" reminder now shows only on the Master Login and Plugins screens.
* Removed: manual translation loading – WordPress.org language packs load automatically.

= 3.2.0 =
* New: every failed login in the log now shows how it came in, e.g. "attempt 2 of 5 (via XML-RPC)", "(via login page)" or "(via REST API)".
* New: REST API logins with an application password are now counted, locked out and logged like any other login. They used to bypass lockouts.
* New: a locked-out IP can't log in through the REST API either.
* Improved: the REST API no longer reveals whether a username exists, when "generic error messages" is on.
* Fixed: a request that passes through two login checks is only counted once.

= 3.1.2 =
* Live Preview on the settings page now shows the "Secured by" footer.

= 3.1.1 =
* "Wayne's Web World" link in the "Secured by" footer now sits on its own line.

= 3.1.0 =
* New: version number in the "Secured by" footer (login, lockout and maintenance pages, alert emails). It updates automatically and shows "+ Pro" when the Pro add-on is active. Can be hidden under Branding.
* New: the footer now also appears on the lockout and maintenance pages.
* Improved: failed logins from a Pro trusted device are logged as "trusted device – not counted".
* Improved: long lockouts are shown in hours/days.
* Developer: new hooks for Pro (wwwml_product_label, wwwml_maintenance_active, wwwml_maintenance_after_message); wwwml_logged now passes the stored values.

= 3.0.2 =
* Fixed: admin notices on the Master Login screen were hard to read (light text on a white box).

= 3.0.1 =
* The emailed unlock link now opens a "Confirm unlock" page – nothing happens until you press the button. Email virus scanners that pre-open links can no longer use up the link or get whitelisted.
* Unlock log entries now show which IP asked for the link.
* Failed logins are logged as "lockouts are switched off – not counted" when lockouts are disabled.
* Admin warning when lockouts are switched off.

= 3.0.0 =
* Merges Master Login Pro 2.9.1 and Login Notifier 4.2.5 into one plugin.
* New: emailed one-time unlock link on the block page.
* New: whitelist supports IP ranges and notes, and always takes priority.
* New: configurable attempts and lockout length; lockouts block the login page only.
* New: locked-out IP list with Unblock buttons; private activity log in the database.
* New: generic login error messages; Cloudflare/proxy IP support; wp-config emergency switch.
* New: automatic import of Master Login Pro and Login Notifier settings.
* Security: the old security-log.txt was publicly readable – the log is now private.
* Security: all email and admin output escaped; test alert now requires admin permission.
* Replaced the deprecated login_headertitle filter; added uninstall clean-up.

== Upgrade Notice ==

= 3.3.4 =
Important on hosts using Imunify360: stops plugin files being wrongly flagged as malware.

= 3.3.3 =
Lockouts can now be set for up to 30 days.

= 3.3.2 =
Easier-to-read settings screen with a clean, light design. Your login page is not changed.

= 3.3.1 =
Fixes hard-to-read rows in the Activity Log on newer WordPress versions.

= 3.3.0 =
The "Secured by" credit is now off by default. Turn it back on under Branding → Credit link if you want it.
