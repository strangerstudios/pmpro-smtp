=== Paid Memberships Pro - SMTP ===
Contributors: strangerstudios
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Improve email deliverability for your membership site. Connect WordPress to trusted SMTP providers and transactional email APIs without upsells.

Forked from Gravity SMTP by Gravity Forms, adapted by Paid Memberships Pro to provide a focused, no-upsells SMTP option for WordPress site owners.

== Description ==

Paid Memberships Pro - SMTP gives site owners a simple way to route WordPress email through a trusted mail provider.

Features include:

* Generic SMTP support for providers like Google Workspace and Gmail app passwords.
* API-based connectors for SendGrid, Mailgun, Postmark, Brevo, Resend, and MailerSend.
* Optional backup provider support for API connectors.
* Sandbox mode for staging and testing.
* Compatibility with Paid Memberships Pro email logging.

From name and from email settings remain managed by WordPress and Paid Memberships Pro.

Automatic backup failover applies only when the primary provider is an API connector. When the primary provider is Custom SMTP, WordPress sends through PHPMailer directly, so the configured backup provider is not used.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/` or install it as usual.
2. Activate the plugin.
3. Go to `Memberships > SMTP`.
4. Choose a provider and save your credentials.
5. Send a test email to confirm delivery.

== Frequently Asked Questions ==

= Can I use this with Google Workspace or Gmail? =

Yes. Use the `Custom SMTP` connector with:

* Host: `smtp.gmail.com`
* Port: `587`
* Encryption: `TLS`
* Authentication: enabled
* Username: your full Google email address
* Password: your Google app password

= Does this replace PMPro email logging? =

No. PMPro core continues to handle email logging.

= Are emails formatted the same on an API provider as with Custom SMTP? =

Yes. PMPro's email formatting — including the optional `email_header.html` / `email_footer.html` theme templates — is applied on both the `Custom SMTP` (PHPMailer) path and the API connector path.

= Can I configure PMPro SMTP using wp-config.php constants? =

Yes. Defining `PMPRO_SMTP_*` constants in `wp-config.php` overrides stored database settings at runtime, locks the corresponding fields on `Memberships > SMTP`, preserves existing database values on save, and never echoes constant-defined secrets into the HTML page source.

Core constants:

* `PMPRO_SMTP_PROVIDER` (alias: `PMPRO_SMTP_ACTIVE_CONNECTOR`) — Active connector slug (`generic`, `sendgrid`, `mailgun`, `postmark`, `brevo`, `resend`, `mailersend`, or `''`).
* `PMPRO_SMTP_BACKUP_PROVIDER` (alias: `PMPRO_SMTP_BACKUP_CONNECTOR`) — Optional backup API connector slug.
* `PMPRO_SMTP_TEST_MODE` — Boolean (`true` or `false`) to force Sandbox Mode on or off.
* `PMPRO_SMTP_TIMEOUT` — Positive integer connection timeout in seconds (default `15`).

Connector constants:

* Custom SMTP (`generic`): `PMPRO_SMTP_GENERIC_HOST` (`PMPRO_SMTP_HOST`), `PMPRO_SMTP_GENERIC_PORT` (`PMPRO_SMTP_PORT`), `PMPRO_SMTP_GENERIC_ENCRYPTION` (`PMPRO_SMTP_ENCRYPTION`), `PMPRO_SMTP_GENERIC_AUTH` (`PMPRO_SMTP_AUTH`), `PMPRO_SMTP_GENERIC_USERNAME` (`PMPRO_SMTP_USERNAME`), `PMPRO_SMTP_GENERIC_PASSWORD` (`PMPRO_SMTP_PASSWORD`), `PMPRO_SMTP_GENERIC_FORCE_FROM_EMAIL` (`PMPRO_SMTP_FORCE_FROM_EMAIL`).
* SendGrid: `PMPRO_SMTP_SENDGRID_API_KEY`
* Mailgun: `PMPRO_SMTP_MAILGUN_REGION` (`us` or `eu`), `PMPRO_SMTP_MAILGUN_API_KEY`, `PMPRO_SMTP_MAILGUN_DOMAIN`
* Postmark: `PMPRO_SMTP_POSTMARK_SERVER_TOKEN`
* Brevo: `PMPRO_SMTP_BREVO_API_KEY`
* Resend: `PMPRO_SMTP_RESEND_API_KEY`
* MailerSend: `PMPRO_SMTP_MAILERSEND_API_TOKEN`

= How do I adjust the SMTP connection timeout? =

PMPro SMTP defaults to a 15-second timeout (`$phpmailer->Timeout` and `$phpmailer->getSMTPInstance()->Timelimit`) so blocked outbound SMTP ports do not hang PHP workers for 300 seconds. PHPMailer's `SMTP::data()` doubles `Timelimit` to 30 seconds by default while waiting for the end-of-message reply; sites routing through slow scanning or antivirus relays can raise the timeout using the `PMPRO_SMTP_TIMEOUT` constant or the `pmpro_smtp_timeout` filter:

`add_filter( 'pmpro_smtp_timeout', function() { return 30; } );`

== Changelog ==

= 0.1.3 - 2026-11-19 =
* BUG FIX: Fixed an issue where Mailgun emails with attachments could fail if another plugin filters `random_password`. #6 (@dparker1005)
* BUG FIX: The Postmark, SendGrid, Mailgun, and Resend connectors now keep `List-Unsubscribe` headers, so email apps can show their unsubscribe button. #7 (@dparker1005)

= 0.1.2 - 2026-09-29 =
* SECURITY: Improved sanitization and escaping throughout the plugin to resolve Plugin Check security findings. #5 (@dparker1005)

= 0.1.1 - 2026-07-17 =
* BUG FIX: Fixed an issue where emails sent through API-based connectors were missing PMPro's email formatting. #4 (@dparker1005)

= 0.1 - 2026-07-15 =
* Initial release.
