=== Nice Rank SEO ===
Contributors: nicerankseo
Tags: seo, redirects, schema, local seo, leads
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.10
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Search titles, structured data, redirects, local business details, a page-by-page task list and form leads. Works alone or with Nice Rank.

== Description ==

Nice Rank SEO looks after how your site appears in search results and tells you, page by page, what to fix next.

Everything below works without an account and without paying for anything.

**Search appearance**

* Search titles and descriptions from templates, or written per page in the editor with a live Google preview.
* Open Graph and X card tags for sharing.
* Structured data for your site, organisation, pages and articles.
* The WordPress XML sitemap switch and an optional `llms.txt`.

**Finding and fixing problems**

* A scan of every published page: missing or long titles and descriptions, thin pages, images without alt text, pages nothing links to.
* A task list with a progress bar, built from what the scan found.

**Tools**

* Redirects (301, 302 and 410), automatic redirects when a page's address changes, and a list of addresses visitors asked for that don't exist.
* Local SEO: your business address, contact details and opening hours as structured data, with shortcodes and a block to show them.
* A robots.txt editor, with tick boxes to ask AI crawlers not to read the site.
* Integrations: Google Analytics, Google Tag Manager, and Google and Bing site verification, working alongside Site Kit by Google.
* Import from Yoast SEO, Rank Math, All in One SEO and SEOPress, so titles, descriptions and keyphrases come with you.

**Leads**

* Saves enquiries from the built-in form, Contact Form 7, WPForms, Gravity Forms, Elementor Pro forms, Fluent Forms and, if you switch it on, WooCommerce checkout.
* Emails you each lead from the built-in form.
* Works with WordPress's personal data export and erase tools.

If another SEO plugin (Yoast SEO, Rank Math, SEOPress or All in One SEO) is active, Nice Rank SEO leaves titles, tags and structured data to it.

**Optional: connect to Nice Rank**

Nice Rank is a marketing platform from Nice Rank Marketing. Connecting a site is optional and needs a Nice Rank account. Once connected:

* leads are added to your Nice Rank contacts,
* articles approved in Nice Rank arrive here as WordPress drafts, which you review and publish yourself,
* each page shows its clicks and position in search,
* when you publish a post, Nice Rank can prepare social posts about it for you to review.

Connecting never asks for a WordPress password. Nice Rank does not sign in to your site and does not call it; your site asks Nice Rank.

== External services ==

This plugin can use two outside services. Neither is contacted until you choose to use it.

**Nice Rank (nicerankmarketing.com)**

Used only after an administrator connects the site in Nice Rank SEO › Setup. Nothing is sent before that, and pressing Disconnect stops it.

What is sent, and when:

* When connecting: the site address, the plugin version and the WordPress version.
* When a lead is saved (and every 15 minutes for any that are waiting): the lead's name, email, phone and message, the other fields of the form, the form's name, the page it was sent from, the first page the visitor landed on, the referring address, campaign tags (utm values), and whether the visitor ticked the marketing opt-in together with the wording they agreed to.
* Once a day: site health facts, namely the plugin, WordPress and PHP versions, whether the site uses https, whether it is hidden from search engines, which other SEO plugin is active, whether addresses are plain or pretty, and how many posts and pages are published.
* When a post is published, if "Social posts for new articles" is on: the post's title, link, summary, featured image address, publish date, categories and tags.
* When you press "Scan and fill from Google" on the Local SEO screen: nothing but the request itself. Nice Rank answers with the business details it holds from your Google Business Profile.
* When drafts are fetched: which drafts were saved here, and the link of any that you later published. On the same check, structured data waiting in Nice Rank is fetched, and Nice Rank is told which page each one was saved on, or why it could not be. If a draft has a featured image, the picture is then downloaded from Nice Rank's file storage, hosted by Supabase (an address ending in supabase.co), through a link that stops working within an hour. Nothing about the site is sent with that download.

The service is provided by Nice Rank Marketing: https://nicerankmarketing.com

* Terms: https://nicerankmarketing.com/terms
* Privacy: https://nicerankmarketing.com/privacy

**Google Analytics and Google Tag Manager**

Used only if you enter a Google Analytics measurement ID or a Tag Manager container ID in Settings › Integrations. Until then nothing is loaded from Google and nothing is sent.

When an ID is saved, each public page loads Google's tag (`gtag.js` or `gtm.js`) from googletagmanager.com in the visitor's browser. Google then receives what its tag collects: the page address and title, the referring address, the visitor's IP address and browser details, and its own cookie identifiers. Visits by signed-in editors and administrators are left out unless you switch that off. If Site Kit by Google is active and already adds the same tag, this plugin does not add it again.

* Terms: https://marketingplatform.google.com/about/analytics/terms/us/
* Tag Manager terms: https://marketingplatform.google.com/about/analytics/tag-manager/use-policy/
* Privacy: https://policies.google.com/privacy

The Google and Bing verification codes are printed as meta tags on your own pages; nothing is sent to either service by this plugin.

**Google Maps**

Used only on pages where you place the `[nice_rank_map]` shortcode or the business details block with the map shown. The map is loaded from Google by the visitor's browser, which sends Google the visitor's IP address and the business address or map position you saved. Nothing is sent to Google from the admin screens.

* Terms: https://www.google.com/intl/en/help/terms_maps/
* Privacy: https://policies.google.com/privacy

== Privacy ==

* Leads are stored in your site's own database. You can set how long they are kept in Settings › Leads.
* If "Remember where leads come from" is on, the plugin sets one first-party cookie (`nrseo_attr`, 30 days) holding the first page visited, the referring address and campaign tags, so a lead can show where the visitor came from. It is not shared with anyone unless the site is connected to Nice Rank, in which case it travels with the lead.
* The list of missing pages keeps the address asked for, a count and a date. It does not keep IP addresses.

== Installation ==

1. Upload the plugin and activate it.
2. Open Nice Rank SEO. A short welcome setup asks for what the plugin needs; you can finish it later. The Setup screen has the rest.
3. To use it by itself, press "Use without Nice Rank" in the connect step. To connect, press Connect and sign in to Nice Rank in the window that opens.

== Frequently Asked Questions ==

= Do I need a Nice Rank account? =

No. The SEO tools, the task list, redirects, Local SEO, the robots.txt editor and lead capture all work without one.

= Does connecting need a WordPress password or application password? =

No. The site and Nice Rank agree a key between them when you connect. Nice Rank never signs in to your site.

= I already use another SEO plugin. Will they clash? =

No. While Yoast SEO, Rank Math, SEOPress or All in One SEO is active, this plugin does not write titles, tags or structured data.

= My robots.txt rules are not showing. =

If your site has a real `robots.txt` file on its server, crawlers read that file and WordPress is never asked. Remove the file to use the rules from this plugin.

= What is removed when I delete the plugin? =

Its tables, settings, scheduled tasks and per-page data. Titles and descriptions it wrote into another SEO plugin's fields stay.

== Changelog ==

= 1.2.10 =
* Fix: the XML sitemap address (/wp-sitemap.xml) could return "not found" on a site where another SEO plugin had previously switched the WordPress sitemap off. The plugin now repairs the address by itself.

= 1.2.9 =
* The sharing image is optional: without one, the organisation logo is used, so the same picture is not asked for twice.
* A welcome setup: a short, five-step pop-up on the plugin's screens for a new site, asking for the site name, organisation, business details and tracking ids. It can be left and picked up later.

= 1.2.8 =
* Settings › Integrations: Google Analytics, Google Tag Manager and Google and Bing site verification. Works alongside Site Kit by Google.
* Local SEO: a link to your Google Business Profile, and a button that fills the form from it when the site is connected to Nice Rank.
* The plugin's item in the WordPress sidebar shows the Nice Rank mark.
* The arrows on Scan and the other refresh buttons turn while they work.

= 1.2.7 =
* Structured data made in Nice Rank's Schema Builder now arrives on the page it was made for and waits in that page's Nice Rank SEO box. It is added to the page only when you tick "Add to this page", and can be removed the same way.

= 1.2.6 =
* Drafts from Nice Rank now get the categories, tags and featured image chosen there. A category that does not exist yet is created.

= 1.2.5 =
* Scripts and styles are loaded through WordPress's own functions throughout.
* Markup built for the plugin's screens is cleaned as it is printed.

= 1.2.4 =
* Import now also copies from Rank Math, All in One SEO and SEOPress.

= 1.2.3 =
* Import from Yoast SEO: copies each page's search title, description, focus keyphrase and hidden-from-search choice, and the site basics. Settings › Import.

= 1.2.2 =
* The logo is set in Manrope, the font the Nice Rank app uses. The font file is included in the plugin (SIL Open Font License 1.1, see assets/fonts/OFL.txt); nothing is loaded from another site.

= 1.2.1 =
* Passes every Plugin Check check.
* Readme: links to the Nice Rank terms and privacy policy.

= 1.2.0 =
* Renamed for WordPress.org: text domain and plugin folder are now `nice-rank-seo`.

= 1.1.0 =
* Redirects with a missing-pages list, Local SEO and a robots.txt editor.
* Each screen is listed in one menu only.
* Redesigned SEO box in the editor.
* Published posts can be sent to the Nice Rank scheduler.

= 1.0.0 =
* First version.
