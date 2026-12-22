# Security Policy

## Supported versions

| Version | Supported |
|---------|-----------|
| 1.1.x   | Yes       |
| < 1.1   | No        |

## Reporting a vulnerability

Do **not** open a public issue for security problems.

Email **[support@mudrava.com](mailto:support@mudrava.com)** with:

- a description of the vulnerability and its potential impact,
- the exact steps to reproduce it,
- the plugin, WordPress and PHP versions involved.

We aim to acknowledge reports within 2 business days and will keep you
informed about the fix timeline. Please give us time to patch before public
disclosure.

## Security posture of this plugin

- Every AJAX endpoint requires a valid nonce **and** the `manage_options`
  capability; there are no unauthenticated endpoints.
- All stored input is sanitized (`esc_url_raw`, `wp_kses_post`, strict
  allow-lists); all output is escaped at render time.
- Sensitive tweaks (username editing, forced logout) are admin-only and
  enforced server-side, not hidden in the UI.
- The plugin stores no credentials and collects no telemetry. The Test Email
  action uses the configured mail transport and may make outbound SMTP requests.
- `uninstall.php` removes every option the plugin creates.

Thank you for helping keep the WordPress community safe.
