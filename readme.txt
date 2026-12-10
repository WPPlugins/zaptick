=== Zaptick ===
Contributors: zaptick
Tags: lead capture, utm tracking, contact form 7, elementor forms, whatsapp
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send leads from any WordPress form to Zaptick, with UTM and ad click ID attribution. No code, no Zapier.

== Description ==

Zaptick connects the forms already on your WordPress site to your Zaptick workspace. Every submission arrives in Zaptick as a lead, ready for WhatsApp, email and SMS follow-up, webinar registration and attribution reporting.

**Works with the form plugins you already use**

* Contact Form 7
* WPForms
* Gravity Forms
* Ninja Forms
* Fluent Forms
* Formidable Forms
* Elementor Pro Forms

Connect your Zaptick account once with your API key. Every detected form is listed on one screen: open a form, choose where each answer goes (name, phone, email or one of your own Zaptick custom fields, listed by name) and switch it on.

**Features**

* One API key for the whole site, with a connection check that shows which Zaptick account you are connected to.
* Your Zaptick custom fields are offered by name, and form fields are matched to them automatically.
* "+ Add custom field": type any Zaptick custom field key and pick the form field that fills it.
* Send any answer as a tag too.
* Phone numbers are formatted to international (E.164) format using a default country code you choose.
* Add tags to every lead from a form.
* **UTM and click ID attribution:** utm_source, utm_medium, utm_campaign, utm_term, utm_content, fbclid, gclid and ttclid are captured from the visitor's landing URL, remembered across pages, and attached to the lead. Your forms need no hidden fields.
* Optional site-wide Zaptick Pixel: paste your Pixel ID and it loads on every page.
* Delivery log and a "Send test lead" button on every form, so you can see exactly what was sent and what Zaptick replied. The forms list shows when each form last sent a lead.
* Fast: nothing is fetched from Zaptick while admin screens load, and leads are sent after the visitor's page has finished.

== External services ==

This plugin connects to Zaptick (https://zaptick.io), a customer communication and lead management platform. A Zaptick account and API key are required for the plugin to send anything.

**Lead delivery (Zaptick API)**

* What is sent: when a visitor submits a form that you have set up and switched on, the plugin sends the values you mapped (for example name, phone, email, tags, webinar name and custom fields) plus any captured UTM parameters and ad click IDs (fbclid, gclid, ttclid).
* When: once per submission of a connected form, and when an administrator clicks "Send test lead".
* Where: the API URL in Settings (by default https://zaptick.io/api/contacts), authenticated with your API key, which is sent server-side only.

**Account check and custom field list (Zaptick API)**

* What: your API key only. Zaptick replies with your account name and your custom contact fields.
* When: only when an administrator clicks "Save & connect" or "Reload from Zaptick" in Settings.
* Where: https://zaptick.io/api/account/status and https://zaptick.io/api/custom-fields.

**Zaptick Pixel (optional)**

* What: if an administrator enters a Pixel ID in Settings, the script https://zaptick.io/api/track/zt.js is loaded on every front-end page. The pixel records page views, ad click IDs and form submissions for attribution in Zaptick.
* When: on every front-end page load, only while a Pixel ID is set. Leave the field empty to disable it.

Zaptick Terms of Service: https://zaptick.io/terms
Zaptick Privacy Policy: https://zaptick.io/privacy

== Privacy ==

To attribute leads to the ad they came from, the plugin sets a first-party cookie named `zaptick_attr` when a visitor lands on a page whose URL contains UTM parameters or ad click IDs. It stores only those parameter values (no personal data) and expires after the number of days set in Settings (default 90). It is read only when that visitor submits a connected form.

If your site uses a cookie consent tool, classify `zaptick_attr` and the Zaptick Pixel as marketing/analytics. Remember to describe the data you send to Zaptick in your own privacy policy.

== Installation ==

1. Install and activate the plugin from Plugins → Add New, or upload the `zaptick` folder to `/wp-content/plugins/`.
2. In Zaptick, create an API key (Leads → Integrations → REST API & webhooks → API keys & docs).
3. In WordPress, open **Zaptick → Settings**, paste the API key and click **Save & connect**.
4. Open the **Forms** tab (your forms are listed automatically) and click **Set up** on a form.
5. Choose where each answer goes, keep **Send leads** switched on and click **Save changes**.
6. Click **Send test lead** and check **Recent deliveries** on the same screen.
7. Optional: enter your Pixel ID under **Ad tracking** in Settings.

== Frequently Asked Questions ==

= Do I need a Zaptick account? =

Yes. The plugin sends leads to your Zaptick workspace and needs an API key from it.

= My form is not listed. =

Make sure the form plugin is active and the form has been saved, then click **Refresh list** on the Forms tab. Elementor forms must be built with the Elementor Pro Form widget.

= Do I need hidden UTM fields in my forms? =

No. Keep **Send ad tracking** switched on for the form and they are captured from the visitor's URL. If a form does have a field with the same name (for example `utm_campaign`), that value is used first. Other hidden fields such as `utm_id` or `utm_adset_id` are sent too.

= How do I send an answer to one of my Zaptick custom fields? =

Pick the custom field next to the form field in the table, or click **+ Add custom field**, type the field's key from Zaptick and choose the form field whose answer fills it.

= What if the visitor lands on one page and submits the form on another? =

The UTMs from the landing page are remembered in a cookie, so they are still attached. If the visitor later arrives through a different tracked link, the newer values replace the older ones.

= I already installed the Zaptick Pixel another way. =

Leave the Pixel ID field empty so the pixel is not loaded twice.

== Changelog ==

= 2.1.1 =
* Copes with slow Zaptick replies (about 16 seconds today): a lead now waits up to 45 seconds instead of 20 (in the background, the visitor never waits), and "Save & connect" waits up to 30 seconds instead of 8.
* "Save & connect", "Reload from Zaptick" and "Send test lead" show that they are working and can't be clicked twice.

= 2.1.0 =
* "+ Add custom field" on every form: type the key of a Zaptick custom field and pick the form field whose answer fills it. Add as many as you need; ✕ removes one. Works without loading the field list from Zaptick.
* Everything else (field table, tags, ad tracking and UTMs) sends exactly as in 2.0.0.

= 2.0.0 =
* New look: Forms and Settings tabs, connection status in the header, status and last lead for every form, cleaner form screen with a save bar that stays in view.
* One Zaptick API key for the whole site, checked with Zaptick ("Connected · your account"). Existing forms keep working: the key they used becomes the site key.
* Your Zaptick custom field list is stored once (loaded with the API key, or pasted from zaptick.io/api/custom-fields while Zaptick does not allow API keys there) and offered by name on every form.
* Much faster: admin screens no longer call Zaptick while loading (1.6.0 could wait over 15 seconds), and the form list is cached for an hour.
* Extra utm_… hidden fields (utm_id, utm_adset_id, utm_ad_id, …) are sent with ad tracking automatically and no longer clutter the field list.

= 1.6.0 =
* The "Send to Zaptick as" dropdown now lists the custom fields of your own Zaptick account, by name, loaded with the API key you enter (each account sees its own fields). Form fields are matched to them automatically.
* "Another custom field (type its key)" is still there for anything not listed; keys that don't exist in your account are flagged.
* New forms start with the API key saved for your other forms.

= 1.5.0 =
* New, simpler Configure screen: one row per form field with a "Send to Zaptick as" choice (Name, Email, Phone, Custom field, Webinar / batch name, Don't send) and an "Add answer as tag" tick. Custom field keys are filled in from the form labels.
* Ad tracking (UTMs and click IDs) is now one on/off switch; API URL, header and country code moved under "Advanced settings".
* Name fields with a single box show as one row instead of two.
* Forms set up with an older version keep sending exactly as before; opening them shows the old choices copied into the new screen, ready to save.

= 1.4.0 =
* New: "Custom Fields & Tags" on each form's Configure screen. Send any form field into any of your Zaptick custom fields by entering its key (e.g. your_city); keys are suggested from the form labels.
* New: "Add as tag" per form field, so answers also appear as contact tags (e.g. "City: Pune", or just the answer).
* Changed: the fixed Profession / Challenge / Readiness rows are only shown on connections that already use them.

= 1.3.2 =
* Fixed: Fluent Forms fields were not detected, so the mapping dropdowns only showed "Not mapped" and "Static text". Name and Address parts (e.g. First Name) can now be mapped on their own.
* Fixed: Fluent Forms submissions are sent once, using the current submission hook (with the legacy hook as a fallback).
* Fixed: Elementor Forms submissions did not match their saved connection, so nothing was sent. Revisions no longer show up as duplicate forms.
* Fixed: Contact Form 7 leads are sent even when the site's email fails.
* Improved: a new connection pre-selects the Name, Email and Phone fields; phone numbers typed with a leading 0 get the right country code.

= 1.3.1 =
* Form submissions are no longer slowed down by the Zaptick API: leads are now sent in the background after the visitor's response is returned (with a WP-Cron fallback on servers that can't end the request early).

= 1.3.0 =
* Renamed internally to the `zaptick` slug for the WordPress.org directory. Connections saved by earlier builds are migrated automatically.
* The Zaptick Pixel is now loaded with wp_enqueue_script (async).
* Added an uninstall routine that removes the plugin's options and log table when the plugin is deleted.
* Hardened input sanitization and output escaping.
* Default tag for new connections is now `website-lead`.

= 1.2.0 =
* Added UTM Medium, Campaign, Term, Content and fbclid / gclid / ttclid mapping.
* New "Auto-capture from visitor URL" source for UTM and click ID rows.
* New Site Settings: optional Zaptick Pixel ID and UTM remember window.

= 1.1.0 =
* Per-form field mapping, live submission delivery, delivery log and test payloads.
* Phone formatting to E.164.

= 1.0.0 =
* Initial release: form detection across supported form plugins.

== Upgrade Notice ==

= 2.1.1 =
Leads no longer fail when Zaptick is slow to answer.

= 2.1.0 =
Adds "+ Add custom field" to each form, to send any form answer to a Zaptick custom field by typing its key.

= 2.0.0 =
New screens and one API key for the whole site. After updating, open Zaptick → Settings, click "Save & connect", and add your custom field list.

= 1.6.0 =
Custom fields are now loaded from your Zaptick account. Open each form, check the choices and click Save.

= 1.5.0 =
Much simpler Configure screen. Open each connected form, check the choices and click Save.

= 1.4.0 =
Map form fields to your own Zaptick custom fields and add answers as tags.

= 1.3.2 =
Fluent Forms fields now show up for mapping, and Elementor Forms leads are delivered again.

= 1.3.1 =
Forms submit instantly again; leads are delivered in the background.

= 1.3.0 =
First WordPress.org release. Existing connections are migrated automatically.
