# Fluko QR Tickets for WooCommerce

![Fluko QR Tickets for WooCommerce](.wordpress-org/banner-1544x500.png)

QR code tickets for any WooCommerce product: a ticket per unit, an email with
QR codes and a PDF, and check-in from a phone browser.

The plugin is free, there is no paid version.

## What it does

<img src=".wordpress-org/screenshot-1.png" alt="The ticket on the customer's phone and the scanner at the door" width="820">

- A product becomes a ticket with one checkbox: an event on a date, a pass
  with several entries, or a ticket valid for some days. Variations can be
  tickets of their own.
- Every unit bought gets its own ticket with a QR code and a number, issued
  when the order is paid and voided when it is cancelled or refunded.
- The customer gets an email with the QR codes and a PDF for printing, a
  ticket page that works without a login, a calendar file and a Tickets tab
  in My Account. Attendee names can be typed for every ticket.
- Staff check tickets at `yoursite.com/?fluko-scanner=1` with the phone
  camera, a typed number or a USB or Bluetooth scanner. Every scan is
  decided by the server, so one ticket cannot let two people in at two
  doors.
- Personal staff links open the scanner for volunteers without a WordPress
  account, limited to some products or to a last day.
- Attendance per product, the ticket list with search and filters, CSV
  exports, void, reissue and send again.
- Personal data export and erasure, a log of its own and a status in Site
  Health.
- Translations to Ukrainian and Russian.

| The email and the PDF | All tickets |
|---|---|
| ![The email with QR codes and the PDF ticket](.wordpress-org/screenshot-2.png) | ![The ticket list with search and filters](.wordpress-org/screenshot-3.png) |

| One ticket | Attendance |
|---|---|
| ![A ticket with its check-in log](.wordpress-org/screenshot-4.png) | ![Tickets sold and attendees per product](.wordpress-org/screenshot-5.png) |

| Staff links | The product |
|---|---|
| ![Personal scanner links for staff](.wordpress-org/screenshot-6.png) | ![The Ticket tab of a product](.wordpress-org/screenshot-7.png) |

| The order page and My Account on Storefront | Settings |
|---|---|
| ![Tickets with attendee names on the order page and in My Account](.wordpress-org/screenshot-8.png) | ![Logo, colour and data settings](.wordpress-org/screenshot-9.png) |

## Requirements

- WordPress 6.7 or newer
- WooCommerce 10.0 or newer
- PHP 8.1 or newer

## Installation

Download the archive from the release on this page and upload it on the
Plugins screen. Then open WooCommerce > Fluko QR Tickets and follow the first
steps: make a product a ticket, send a test ticket to yourself and open the
scanner on your phone.

## Help

Questions and bug reports go to support@vitaliihura.com. Security issues go to
the same address with Security in the subject, see [SECURITY.md](SECURITY.md).

## For developers

The compiled scripts and styles in `assets/dist` are built from `assets/src`:

```bash
npm ci && npm run build
```

Every hook appeared in 1.0.0, signatures stay stable within a minor version
and a new argument is only ever added at the end. Tickets come to the
callbacks as arrays with `id`, `code`, `order_id`, `order_item_id`, `unit`,
`product_id`, `variation_id`, `mode`, `valid_from`, `valid_to`, `uses_total`,
`uses_left`, `status`, `void_reason`, `holder_name` and `holder_email`, never
with the secret token of the ticket link.

| Hook | Type | What it is for |
|---|---|---|
| `fluko_tickets_loaded` | action | Runs after the plugin has built its modules, add-ons hook in here: `$plugin` |
| `fluko_tickets_issued` | action | A ticket was issued for a paid order: `$ticket`, `$order` |
| `fluko_tickets_voided` | action | A ticket stopped working: `$ticket`, `$reason` (`refund`, `order_status`, `manual`, `reissued`, `removed`), `$order` |
| `fluko_tickets_restored` | action | A voided ticket works again: `$ticket`, `$reason`, `$order` |
| `fluko_tickets_checked_in` | action | A ticket was let in: `$ticket`, `$context` with `user_id`, `key_id` and `device` |
| `fluko_tickets_check_in_undone` | action | A check-in was taken back: `$ticket`, `$context` |
| `fluko_tickets_template` | filter | The template file of a storefront part: `$file`, `$name` |
| `fluko_tickets_log_directory` | filter | The folder of its own log files: `$directory` |
| `fluko_tickets_log_retention_days` | filter | How many days its own log files are kept: `$days` |

For example, a message to the box office when a ticket is let in:

```php
add_action( 'fluko_tickets_checked_in', function ( array $ticket, array $context ) {
    error_log( sprintf( 'Ticket %s in at %s', $ticket['code'], $context['device'] ) );
}, 10, 2 );
```

A theme replaces a storefront template with a copy in
`yourtheme/fluko-qr-tickets-for-woocommerce/`: `ticket-page.php`,
`ticket-missing.php`, `order-tickets.php`, `account-tickets.php`,
`email-order-tickets.php` and `email-order-tickets-plain.php`. The Tickets
email is replaced like the WooCommerce emails, with
`yourtheme/woocommerce/emails/fluko-tickets.php` and its `plain` copy. The PDF
and the scanner page are not replaced by themes.

The scanner talks to the REST namespace `fluko-tickets/v1`: `GET
/check-in/session`, `POST /check-in`, `POST /check-in/inspect` and `POST
/check-in/undo`. They take a signed-in user with the `fluko_tickets_check_in`
capability or a staff key in the `X-Fluko-Staff-Key` header, never in the
address, and allow 120 requests a minute per user or key.

## License

GPL-2.0-or-later, see [LICENSE](LICENSE). QR codes are built with
chillerlan/php-qrcode under the MIT License, PDF tickets with dompdf under
the LGPL 2.1, the scanner falls back to zxing-wasm under the MIT License, the
Inter and Unbounded fonts are under the SIL Open Font License 1.1 and DejaVu
Sans under its own free license, see `licenses`.
