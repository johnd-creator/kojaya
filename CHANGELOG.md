# Changelog

All notable changes to the Kojaya application are documented here.

## [Unreleased]

### Added

- Member Store Credit Ledger — signed-balance store-credit account for
  cooperative members, usable as a `MEMBER_STORE_ACCOUNT` POS payment method.
  Includes immutable ledger entries, configurable credit limits, cash and
  verified-transfer funding, staff delegation with rate-limited PIN,
  organization-scoped authorization, idempotent posting with PostgreSQL
  row-level locking, FIFO debt-age reporting, member-facing API, and admin
  management/reporting surfaces. See `docs/member-store-credit-ledger.md`.
- `view_store_credit`, `view_store_credit_all`, `manage_store_credit`,
  `manage_store_credit_limit`, `cashier_store_credit`,
  `approve_store_credit_transfer`, `adjust_store_credit`, and
  `report_store_credit` permissions.

- `v0.1.0` was tagged and published as an internal-alpha GitHub pre-release at
  `ad8bc3afc9b62f549e4f054e181ef9decbecb341` (PR #10 merged; main CI green).
- Document 08 (release staging, staging operations, and mobile pilot readiness)
  is merged to `main` as post-release roadmap; it is not part of the `v0.1.0`
  tag (post-release commit `ed8f2026c35508471385ad49ae23a24189b642b1`).
- Workstreams 08-B through 08-G (staging deployment proof, backup/restore/
  rollback, observability, secret validation, Android pilot, and legacy test
  recovery) remain planned, not executed.
- Stable PHP 8.4-compatible Composer remediation is recorded in `composer.lock`;
  critical, high, and unknown advisories are cleared, with medium/low residual
  risk documented in the release-readiness report.

## [1.1.4] - 2026-12-24

### Fixed

- Run `cooperative:fail-overdue-dues` daily at `00:00` `Asia/Jakarta` (WIB)
  instead of `00:05` `UTC` (`07:05` WIB), and evaluate overdue `WAJIB` date
  cutoffs in `Asia/Jakarta` so unpaid/partial mandatory dues transition to
  `FAILED` right after `23:59:59` WIB on the fifth (at `00:00` WIB on the
  sixth).

No application migration is added. Set `APP_VERSION=1.1.4` during deployment.
Tag/release publication and server deployment are tracked separately.

## [1.1.3] - 2026-12-23

### Changed

- Monthly mandatory dues (`WAJIB`) that remain `UNPAID` or `PARTIAL` past their
  fifth-day due date (from the sixth of the following month) are now marked
  `FAILED` by `cooperative:fail-overdue-dues` (scheduled daily at `00:05`) and
  can no longer be paid across admin, member portal, advance payment, and API
  flows. Failed invoices create no payments or ledger entries, so member savings
  totals reflect only actually paid amounts.
- Admin dues index reports `failed_count` and excludes `FAILED` invoices from
  `total_outstanding`. Member portal savings displays `Gagal dibayar` status,
  `failed_invoices` summary count, and hides payment actions on failed dues.

No application migration is added. Set `APP_VERSION=1.1.3` during deployment.
Tag/release publication and server deployment are tracked separately.

## [1.1.2] - 2026-12-21

### Security

- Upgrade Fortify from v1.35.0 to v1.45.0 to resolve login throttling and
  login timing advisories detected by the post-merge dependency audit.
- Include the 16 required transitive dependencies approved by the operator.
  Passkey login remains disabled; existing authentication features and API
  contracts remain configured as before. Audit exclusions are unchanged.

No application migration is added. New Symfony transitive packages remain on
the compatible 7.4 line; verified QA/production runtimes use PHP 8.4.
Set `APP_VERSION=1.1.2` during deployment. Tag/release publication and server
deployment are tracked separately.

## [1.1.1] - 2026-12-21

### Fixed

- Staff payment lists expose cancellation for manual QRIS submissions with
  private proof, PENDING status and no gateway identity, matching the existing
  cancellation service. Organization authorization, audit history and financial
  safeguards remain enforced; cancellation does not settle invoices.

### Added

- Member profile/dashboard API responses include read-only membership type
  codes and labels (AB/ALB) for Android profile and member-card displays.
- Member proof submission accepts manual QRIS alongside transfer. Uploads stay
  private and PENDING until staff approval; status polling recognizes the
  manual review outcome. These changes were merged through PR #134/#135 after
  v1.1.0 and are included in this release.

### Security

- Update the locked phpseclib dependency from 3.0.59 to 3.0.60 to resolve
  newly published dependency audit advisories. Dependency constraints and
  audit thresholds are unchanged.

This release requires no new migration compared with v1.1.0. Set
`APP_VERSION=1.1.1` during deployment and rebuild the configuration cache.
Tag/release publication and QA/production deployment are separate operations.

## [1.1.0] - 2026-12-21

### Advance monthly dues

- Staff preview and record one cash/manual-transfer receipt for 1–12 selected
  monthly dues periods. Existing paid periods are skipped within the same range;
  partial invoices contribute only their remaining amounts.
- Organization-scoped payment groups link invoice payments, existing ledger
  postings, and receipts. Groups are not additional cash postings. Retry keys
  prevent duplicate groups; changed previews and incorrect totals are rejected.
- Printable group receipt, private optional transfer proof, and authorized
  whole-group cancellation. Refunding cash/bank funds remains a separate process.
- Publishing a tag/release does not deploy the application. Apply the reviewed
  forward migration and set APP_VERSION=1.1.0 during a separate deployment.
- Once groups have been posted, an application-only rollback to older code needs
  review: older versions do not enforce whole-group correction guards. Preserve
  schema, audit history and allocation integrity; prefer a reviewed forward fix.

## [0.1.0] - 2026-07-17

### Added

- Document 01 P0 security and correctness remediation baseline.
- Document 02 payment and reservation state-machine remediation baseline.
- Document 03 PII encryption and blind-index foundation with staged rollout controls.
- Document 04 organization authorization and token metadata remediation baseline.
- Document 05 audit, pagination, and contract-test remediation baseline.
- PostgreSQL concurrency enforcement in the main CI baseline.

### Release identity

- Internal Alpha / Cooperative Backend Baseline / Not Production Release.
- Tag `v0.1.0` (immutable) points to `ad8bc3afc9b62f549e4f054e181ef9decbecb341`.
- GitHub Release `v0.1.0` is published as a pre-release.

### Notes

- This is an internal alpha cooperative-backend baseline, not a production release.
- Legacy ERP quarantine, live payment/notification integrations, PII retirement,
  and final token cutover remain outside the completed release claim.
