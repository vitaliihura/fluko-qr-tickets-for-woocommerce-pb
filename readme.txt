=== Fluko QR Tickets for WooCommerce ===
Contributors: vitaliihura
Tags: qr code tickets,event tickets,ticket scanner,check-in,woocommerce tickets
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

QR code tickets for any WooCommerce product: a ticket per unit, email with QR and PDF, and check-in from a phone browser.

== Description ==

Any WooCommerce product can sell tickets: concerts, workshops, tours, classes, museum or pool passes. The plugin is free, there is no paid version.

= Tickets =

A product becomes a ticket with one checkbox. A ticket is for an event on a date with its venue, a pass with several entries, or valid for some days from the purchase. Each variation can be a ticket of its own. Every unit bought gets its own ticket with a QR code and a number, issued when the order is paid and voided when it is cancelled or refunded.

= For the customer =

The customer gets an email with a QR code for every ticket and a PDF for printing. Each ticket has its own page that opens without a login, with a calendar file and a field for the attendee name. Tickets are listed on the order page and in a Tickets tab of My Account.

= At the door =

Staff open the scanner in the phone browser, no app needed, and check tickets with the camera, a typed number or a USB or Bluetooth scanner. The screen answers in big words and colours: admitted, already used with the time, not valid yet or the wrong event. A wrong scan can be taken back.

= Admin screens =

Everything lives in WooCommerce > Fluko QR Tickets.

* Tickets: every ticket of every order, searchable by ticket number, attendee, email or order number and filtered by product, status and issue date. Tick tickets to void them or send them to the customers again, or export the list as CSV. A ticket screen shows its data, the QR code, the check-in log and the actions: void, restore, reissue and send again.
* Attendance: tickets sold and attendees who came for each ticket product, with the attendee list and the check-in log as CSV.
* Staff links: personal scanner links for volunteers without a WordPress account, limited to some products or to a last day. A new link is shown once with its QR code for the staff phone and can be turned off at any time.
* Settings: a logo and a colour for the ticket page and the PDF, attendee names on the scanner, and what happens to the data when the plugin is deleted.

On first run the Tickets screen shows four steps: make a product a ticket, send a test ticket to yourself, open the scanner on your phone from a QR code and scan the ticket from the email. The test ticket is a completed order at zero price, marked as a test, and only the Tickets email goes out for it. The plugin shows its notices only on its own screens.

CSV files open in Excel, Numbers and Google Sheets. Cells that a spreadsheet would run as a formula are written as plain text.

= Logs and diagnostics =

The plugin keeps its own log of errors and warnings and reports problems in Tools > Site Health. WooCommerce > Fluko QR Tickets > Diagnostics shows recent errors, the log and a debug mode that switches itself off. No personal data, card numbers or API keys are written to the log.

= Source code =

The full source, including the uncompressed JavaScript and SCSS in `assets/src`, is in this plugin and on GitHub: https://github.com/vitaliihura/fluko-qr-tickets-for-woocommerce-pb. To build the assets run `npm ci && npm run build`.

The scanner reads QR codes with the browser's own BarcodeDetector where the browser has one, otherwise with `assets/dist/zxing_reader.wasm` and `assets/dist/scanner-zxing.js`, loaded only on the scanner page and only from the plugin folder. They are the reader build of zxing-wasm 3.1.9 (MIT, https://github.com/Sec-ant/zxing-wasm) through barcode-detector 3.2.6 (MIT, https://github.com/Sec-ant/barcode-detector), compiled from ZXing-C++ (Apache 2.0, https://github.com/zxing-cpp/zxing-cpp) at commit 16f1d281f280700abb73ea14b16f6af197a98a09. The build scripts of the wasm file are in the zxing-wasm repository; the SHA-256 of the shipped file is 98354cd653ca45dd875673c34ab4b0e995672f3eda758d6ab79a1ed8b77811f1.


= Libraries and fonts =

QR codes are built with chillerlan/php-qrcode and chillerlan/php-settings-container (MIT), PDF tickets with dompdf and php-font-lib (LGPL 2.1) and the HTML5 parser of Masterminds (MIT). Their classes ship in `vendor-prefixed` under the plugin's own namespace, so they never clash with another copy on the site. The admin screens use the Inter and Unbounded fonts (SIL Open Font License 1.1), loaded only on the plugin screens. PDF tickets use DejaVu Sans for Latin, Cyrillic and Greek. The license texts are in `licenses`.


= Privacy =

A ticket link opens the ticket without a login: the link is the key, like a paper ticket. The ticket page, its PDF and calendar file are never cached, never indexed and never send the link on to another site. Failed lookups are counted per visitor by a salted hash of the IP address, the address itself is not stored. Attendee names are stored with the tickets and shown on the ticket and at the entrance.

Each scan is logged with the time, the result, the staff member or staff key and the device name typed on the scanner. Staff keys are stored only as a SHA-256 hash. A staff link carries the key after `#`, which browsers never send to the server, and the scanner moves it into the phone's storage.

Tickets take part in Tools > Export Personal Data and Erase Personal Data. The export lists every ticket of the email address with its check-ins. The erasure follows WooCommerce: tickets keep the attendee name and email while their order keeps its personal data, and lose them when WooCommerce removes it, on request or by its retention settings. The plugin settings can also remove attendee data 30 to 365 days after a ticket stops working. The ticket number and the check-in log always stay, so attendance figures still add up.

The plugin adds a section to the suggested privacy policy text in Settings > Privacy.

= Accessibility =

The ticket page and the scanner are checked with axe-core against WCAG 2.2 A and AA at phone width. The ticket number is shown as text next to the QR code, every state is a word and not only a colour, scan results are announced to screen readers, the scanner settings sheet keeps the keyboard focus inside while open, and pages reflow at 320 px without scrolling sideways.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate it through the Plugins screen.
3. Open WooCommerce > Fluko QR Tickets and follow the first steps.

== Frequently Asked Questions ==

= What are the requirements? =

WordPress 6.7, WooCommerce 10.0 and PHP 8.1 or newer.

= How do staff check tickets at the door? =

Open `yoursite.com/?fluko-scanner=1` on a phone. Administrators and shop managers can check tickets, and the Ticket checker role can do only that. The scanner uses the phone camera, a typed ticket number or a USB or Bluetooth scanner that types like a keyboard. A phone camera app that opens the ticket link works too: signed-in staff see a Check in button on the ticket page.

= How do I try it before the first sale? =

Tick QR ticket on a product, then press Send a test ticket on the Tickets screen. You get the same email, ticket page and PDF as a customer, and the ticket can be scanned at once. Delete or refund the test order afterwards to void its ticket.

= Can I change when tickets are issued? =

Tickets are issued when the order is paid, in the Processing or Completed status, and voided when it is cancelled, failed or refunded. The email subject, heading and on or off switch are in WooCommerce > Settings > Emails > QR tickets.

= Does the email work with SMTP plugins? =

Yes. The email goes out through wp_mail, so WP Mail SMTP, FluentSMTP and similar plugins send it like any other. When the mail passes through PHPMailer the QR codes are built into the email and the PDF is attached. When a plugin sends past PHPMailer, the QR codes load from the ticket links and every ticket links its PDF instead, so nothing comes out broken.

= Does it work with my theme? =

The ticket page and the scanner are built by the plugin and do not depend on the theme. The tickets on the order page and the Tickets tab in My Account follow the theme: the name fields use the WooCommerce form markup and the button takes the theme button style. They were checked with Storefront, Astra, Kadence, Blocksy, GeneratePress, OceanWP, Hello Elementor, Neve, Twenty Twenty-Five and Twenty Twenty-Four on desktop and phone widths.

= Does the scanner work offline? =

No. Every scan is decided by the server, so one ticket cannot let two people in at two doors at once.

= Can my theme change the storefront markup? =

Yes. Copy a file from the plugin `templates` folder to `yourtheme/fluko-qr-tickets-for-woocommerce/` and edit the copy.

== Screenshots ==

1. The ticket on the customer's phone and the scanner at the door checking it with the camera.
2. The Tickets email with a QR code for every ticket and the PDF for printing.
3. All tickets with search and filters by product, status and issue date.
4. One ticket: its data, the QR code, the actions and the check-in log.
5. Attendance: tickets sold and attendees who came for each ticket product, with CSV exports.
6. Staff links for volunteers without a WordPress account, limited to some products or to a last day.
7. The Ticket tab of a product: an event on a date with its venue and terms.
8. Tickets with attendee names on the order page and the Tickets tab in My Account, on Storefront.
9. Settings: a logo and a colour for the ticket and the PDF, attendee names on the scanner and data removal.

== Changelog ==

= 1.0.0 =
* First release.
