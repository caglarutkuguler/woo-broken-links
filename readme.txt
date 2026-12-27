=== MEG Broken Link Reports for WooCommerce ===
Contributors: megventure
Tags: broken links, 404, redirect, report a problem, woocommerce
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Visitors report broken pages and downloads; addresses that are not found are counted and redirected; product links are checked in the background.

== Description ==

= Problem reports =

* A "Report a problem with this page" button on product pages, a "Report this missing page" button on the page not found page, an optional link on all pages and the shortcode [megv_report_problem].
* Under the downloads in My account, and under the order details of the order received and view order pages, each purchased product with files has a "Report a download problem" button. Such a report is linked to the order, and a private note is added to the order.
* The visitor picks what is wrong (link, page, image, price, information, download, other) and describes it. Guests may leave an e-mail address after ticking a consent box.
* Reports are worked through under WooCommerce > Link reports: status, internal note, bulk actions, a reply link to the reporter.
* Spam protection without a captcha and without IP addresses: a hidden field, a signed token that expires after two hours and needs a few seconds to fill in, five new reports an hour per account, cookie or e-mail address, identical reports of the same day counted on one row, a limit on new reports an hour for the whole shop (60, adjustable) and a cap on stored reports.
* The page saved with a report is always a path of your own site. Web addresses a visitor types in the message are shown as text on the screen and written so that they are not clickable in the e-mail.

= Page not found log =

* Counts each missing address: visits by people, by robots and from links on your own site, the last referring page and the last visit.
* IP addresses and browser names are never stored. E-mail addresses, keys, tokens and long numbers in addresses are hidden. Query strings are dropped unless switched on.
* Scanner addresses are skipped, the table has a maximum size and old entries are removed.

= Redirects =

* One click from the log to a 301 redirect. For a product in the bin, its category is suggested; otherwise a product with a similar name.
* A redirect only applies while the old address is not found, only leads to a page of your own site, and chains and loops are refused.

= Link check =

* Checks links and images in the descriptions of published products and the files of downloadable products, a few at a time in the background (Action Scheduler). Files in your uploads folder are looked up on disk.
* Addresses on other sites are not contacted unless you switch that on. Weekly check: optional.

= E-mails =

* "New problem report" to the shop (on, at most 10 an hour and 50 a day), "Problem reports refused" (on, at most once a day) and a weekly summary (off). All are WooCommerce e-mails.

= What it does not do =

It does not check links in posts, pages, menus or comments, does not rewrite links in your content, has no wildcard or regular expression redirects, and does not import redirects from other plugins.

= Good to know =

* The hourly limit is shared by all visitors, so a wave of spam can also stop real reports until the hour has passed. Visitors are told that their report was not saved.
* A robot that keeps deleting its cookie is stopped only by the limits of the whole shop. There is no captcha.
* With plain permalinks the path of a reported page does not show which page it was; the product is still saved.

* A full-page cache or CDN can answer a missing address without WordPress; such visits are not counted until the cache expires.
* Missing files that the web server answers itself do not reach WordPress and are not logged.
* The download problem button is not added to the block based order confirmation page; it is in My account.

== Privacy ==

Reports hold the message, page, time, the account or the e-mail address given with consent, and a random id from the cookie "megv_bl_v" (30 days, set when the form is opened) used to limit misuse. IP addresses are not used or stored. Reports are deleted after the retention period. They are included in the WordPress personal data export and erase tools, found by e-mail address, account or the billing address of the order. Text a guest typed into the message without any of these cannot be found by those tools. The page not found log holds no IP addresses or browser names.

On a public demo shop, switch off outgoing e-mail and ask visitors not to enter real data.

== Installation ==

1. Upload the plugin and activate it. WooCommerce 10.0 or newer is needed.
2. Settings: WooCommerce > Settings > Products > Link reports.

== Changelog ==

= 1.0.0 =
* First release.
