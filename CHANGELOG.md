# Changelog

All notable changes to `aansh/fonepay-laravel` are documented here.
This project follows [Semantic Versioning](https://semver.org).

## 1.1.0

### Added

- Opt-in config/database connection providers and encrypted database-backed merchant connections.
- Publishable, tenant-agnostic connection migration and `fonepay:test` health-check command.
- Fonepay host allowlisting and credential-change cache invalidation.

## 1.0.0

Initial release.

### Requirements

- PHP 8.3+ (8.4 recommended), Laravel 12 or 13.

### Features

- Signed Fonepay third-party v2 requests (RSA-SHA256 over the exact sent body).
- Cached, single-flighted login tokens per named connection.
- Dynamic QR generation (`generateQrCode`, `createQr`, `generateOrResume`).
- Bank listing with configurable cache.
- Payment status lookup, including concurrent batch lookup.
- Server-side `verifyPayment` with exact decimal comparison.
- Opt-in callback endpoint that verifies the signature and re-reads status.
- Typed exceptions, multi-connection support, and redacted debug logging.
- Optional SVG QR rendering via `bacon/bacon-qr-code`.
