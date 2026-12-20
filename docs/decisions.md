# Kojaya ERP - Architecture Decision Records (ADR)

## Advance monthly dues groups — v1.1.0 candidate

One group represents a single operational cash/transfer receipt and references
existing per-invoice payments. It is not a second cash ledger. Existing payment
approval continues to own invoice balance updates, receipt issuance, ledger
posting, and notification outboxes. The actual receipt date stays in `paid_at`
and ledger `posted_at`; invoice obligation month stays in ledger `period`.

Preview is read-only and uses an optimistic snapshot. Execution revalidates the
selection inside one transaction, serializing the organization retry namespace
and member invoices. The organization/idempotency-key constraint complements
locking; changed payloads on an existing key are refused. Paid periods are skipped
within the requested calendar range; no implicit FIFO allocation to other months.

Whole-group correction reuses the existing System Admin ledger correction
authority and service behavior, including void payment/audit history and invoice
balance restoration. Standalone correction of grouped child payments is blocked.
Database rollback restores all group allocations together; receipt files removed
by the existing correction service are buffered and restored if the transaction
fails. Cash/bank refunds remain outside this operation. Kotlin group UI and
automatic bank debit execution are outside the web-admin feature.

## 🎯 ADR-003: Playwright Chromium sebagai Web UI Audit Foundation

**Status:** ✅ Accepted
**Date:** July 22, 2026
**Deciders:** Development Team

### Context

Kojaya membutuhkan pemeriksaan visual full-screen, accessibility, dan runtime pada browser nyata yang dapat direview bersama artifact CI. Unit test dan screenshot comparison saja tidak cukup untuk memvalidasi alur Inertia/Vue yang sudah ter-render.

### Decision

Gunakan Playwright Test dengan Chromium, `@axe-core/playwright`, environment/database terisolasi, seeder deterministik, storage state per role, dan manifest screenshot sebagai fondasi audit web. Storybook dan Chromatic ditunda ke fase terpisah.

### Consequences

- Baseline dibuat dan direview pada Linux CI; CI tidak pernah memperbarui baseline otomatis.
- Artifact menyatukan screenshot, visual diff, axe JSON, runtime report, dan trace untuk audit UX per-screen.
- Temuan UX/accessibility dicatat terpisah dan tidak mengubah business logic pada foundation PR.

## ADR-UI-001: Inventory-driven web visual audit

**Status:** Accepted
**Date:** July 23, 2026

The Playwright audit uses one machine-readable registry for route ownership,
fixtures, role/auth state, viewport policy, accessibility, manifest, and
baseline validation. Every renderable cooperative/member GET route must be
audited or have a specific non-visual exclusion. Chromium on Ubuntu 24.04,
fixed Laravel/JavaScript time, deterministic seeded data, and no server reuse
are the rendering contract. This prevents a new page from silently bypassing
visual review while keeping UX findings separate from business logic changes.

## ADR-UI-002: Reproducible audit font loading and accessibility scope

**Status:** Accepted
**Date:** July 23, 2026

The audit intercepts the application's Instrument Sans stylesheet and serves
the reviewed weights from committed test assets. This keeps the production
font unchanged while removing CDN availability and font-cache differences from
visual comparison. Accessibility debt fingerprints are enforced on the
mandatory desktop surface; responsive projects remain visual-policy checks
until viewport-specific accessibility fingerprints are intentionally reviewed.

## 📋 What is ADR?

Architecture Decision Records (ADR) document important architectural decisions made during the project. Each ADR captures:
- **Context** - Why was this decision needed?
- **Decision** - What did we decide?
- **Consequences** - What does this mean for the project?

---

## 🎯 ADR-001: Laravel 12 vs Laravel 11

**Status:** ✅ Accepted
**Date:** February 26, 2026
**Deciders:** Development Team

### Context
Project needed a modern PHP framework with long-term support and latest features. Options were:
- Laravel 11 (stable, proven)
- Laravel 12 (latest, cutting-edge)

### Decision
**Chose Laravel 12** (latest version as of February 2026)

**Rationale:**
- Latest PHP 8.2+ features (constructor promotion, readonly properties, enums)
- Modernized structure (no `app/Http/Kernel.php`, middleware in `bootstrap/app.php`)
- Better performance with Laravel Boost
- Future-proof with latest LTS support
- Access to new features (improved queue system, better error handling)

**Consequences:**

**Positive:**
- Modern PHP features improve code quality
- Better performance with Boost
- Smoother upgrade path for next 2-3 years
- Access to latest Laravel ecosystem

**Negative:**
- Less community knowledge/experience available
- Some packages may not be compatible yet
- Debugging resources more limited

---

## 🎯 ADR-002: Vue 3 + Inertia.js vs Filament PHP

**Status:** ✅ Accepted
**Date:** February 26, 2026
**Deciders:** Development Team

### Context
Admin panel needed for ERP system. Options were:
- Filament PHP v3 (admin panel framework)
- Vue 3 + Inertia.js (custom SPA)

### Decision
**Chose Vue 3 + Inertia.js** (custom SPA)

**Rationale:**
- More flexibility for custom UX requirements
- Better mobile responsiveness (important for future mobile apps)
- Reusable Vue components across web and mobile
- TypeScript support for type safety
- Better developer experience (hot reload, fast builds)
- Indonesian compliance requires highly custom UIs

**Trade-offs:**

**Positive:**
- Custom UX tailored to Indonesian cooperative needs
- Shared components between web and future mobile apps
- Better mobile/responsive design
- TypeScript catches bugs at compile time
- Modern development workflow (HMR, fast builds)

**Negative:**
- Initial development slower (no CRUD auto-generation)
- More code to maintain
- Need to build common UI components from scratch
- 2-3 months additional development time

**Mitigation:**
- Use Reka UI (headless components) to speed up development
- Use shadcn-vue for pre-built components
- Create internal component library
- Document patterns and reuse heavily

---

## 🎯 ADR-003: PostgreSQL vs MySQL

**Status:** ✅ Accepted
**Date:** February 26, 2026
**Deciders:** Development Team

### Context
Primary database choice for ERP system. Options:
- MySQL 8.0 (most common for Laravel)
- PostgreSQL 13+ (enterprise features)

### Decision
**Chose PostgreSQL** as primary database

**Rationale:**
- Better for complex queries (JOINs, subqueries)
- Superior JSON support (for flexible schema)
- Better performance at scale
- More reliable transaction handling
- Better indexing options
- Full-text search built-in
- Easier to migrate to cloud providers (AWS RDS, Google Cloud SQL)

**Consequences:**

**Positive:**
- Better query performance for complex reports
- JSON fields for flexible data (audit logs, metadata)
- More reliable for high-traffic scenarios
- Easier scaling path

**Negative:**
- Slightly higher learning curve
- Some Laravel packages optimized for MySQL
- Hosting costs slightly higher

---

## 🎯 ADR-004: UUID vs Auto-Increment IDs

**Status:** ✅ Accepted
**Date:** February 26, 2026
**Deciders:** Development Team

### Context
Primary key strategy for all database tables. Options:
- Auto-increment integers (Laravel default)
- UUID (Universally Unique Identifiers)

### Decision
**Chose UUID primary keys** for all 72 models

**Rationale:**
- **Security:** Non-guessable IDs prevent enumeration attacks
- **Distributed Systems:** Easier to merge data from multiple sources
- **API-First:** Safe to expose UUIDs in API endpoints
- **Multi-tenancy:** Safer for shared databases
- **Privacy:** Harder to guess record counts (e.g., employee count)

**Implementation:**
```php
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Employee extends Model
{
    use HasFactory, HasUuids;
    // UUID primary key is automatic
}
```

**Consequences:**

**Positive:**
- Improved security posture
- Safe API endpoints (no ID enumeration)
- Better support for distributed systems
- Easier data migration/merging

**Negative:**
- Larger indexes (UUIDs are 36 chars vs integers)
- Slightly slower JOINs
- Can't sort by ID to get insertion order
- More complex debugging (human-unfriendly IDs)

**Mitigation:**
- Use `created_at` timestamp for insertion order
- Optimize indexes for UUID columns
- Add `ulid` or `ordered_uuid` for sortable IDs (future)

---

## 🎯 ADR-005: Sanctum vs Passport for API Auth

**Status:** ✅ Accepted
**Date:** March 1, 2026
**Deciders:** Development Team

### Context
API authentication for mobile apps. Options:
- Laravel Passport (OAuth2)
- Laravel Sanctum (API tokens)

### Decision
**Chose Laravel Sanctum** for API authentication

**Rationale:**
- **Simpler:** No need for full OAuth2 complexity
- **Lighter:** Smaller footprint, faster performance
- **Mobile-friendly:** Token-based auth perfect for mobile apps
- **SPA-support:** Can handle both token and session auth
- **Easier integration:** Simpler for mobile developers

**Implementation:**
```php
// routes/api.php
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });
});
```

**Consequences:**

**Positive:**
- Simple token generation and management
- Good performance
- Easy for mobile developers to use
- Supports both token and session auth

**Negative:**
- Tokens don't expire by default (security concern)
- No OAuth2 benefits (refresh tokens, scopes)
- Manual token management required

**Mitigation:**
- Add token expiration in v1.1
- Implement token rotation
- Add token abilities (permissions)
- Monitor token usage

---

## 🎯 ADR-015: Permission-Based Authorization Over Controller Role Checks

**Status:** ✅ Accepted
**Date:** May 16, 2026
**Deciders:** Engineering

### Context
Several controller paths still encoded access decisions directly with role checks or scattered permission checks. Mobile token abilities were also mapped inside `AuthController`, which made future permission changes harder to audit.

### Decision
Move domain authorization into policies and move Sanctum ability mapping into `TokenAbilityResolver`, based primarily on Spatie permissions and model relationships.

### Consequences

**Positive:**
- Controllers use policy methods for cooperative and organization decisions.
- Loan actions are auditable through `LoanPolicy`.
- Mobile token behavior can be tested independently from `AuthController`.
- Project Gantt dependencies now use an Eloquent model instead of raw table writes.

**Trade-off:**
- Role seeders must keep permission assignments accurate because token abilities now derive from permission state.

---

## 🎯 ADR-016: Member API Responses Use Allowlisted Resources

**Status:** ✅ Accepted
**Date:** May 17, 2026
**Deciders:** Engineering

### Context
Kojayaku member endpoints returned several Eloquent models and paginators directly. Laravel model `$hidden` protected sensitive user credentials, but raw serialization still exposed internal columns and made the mobile contract drift whenever models changed.

### Decision
Member-facing API responses must use allowlisted Resources/DTO-style payloads for user, member, invoice, payment, loan, restructure, withdrawal, notification, and support ticket responses.

### Consequences

**Positive:**
- Mobile clients receive a stable response contract.
- Sensitive/internal model fields are not exposed by accident.
- Future model columns do not become public API fields automatically.

**Trade-off:**
- Existing mobile clients must consume the explicit field names rather than raw database foreign-key fields.

---

## 🎯 ADR-006: Service Layer Pattern

**Status:** ✅ Accepted
**Date:** March 5, 2026
**Deciders:** Development Team

### Context
Business logic organization approach. Options:
- Fat Controllers (logic in controllers)
- Service Layer (separate business logic classes)
- Domain-Driven Design (complex)

### Decision
**Chose Service Layer Pattern**

**Rationale:**
- **Separation of Concerns:** Controllers handle HTTP, Services handle logic
- **Reusability:** Services can be reused across controllers
- **Testability:** Easier to unit test services
- **Maintainability:** Business logic in one place
- **Clarity:** Clear distinction between HTTP and business logic

**Implementation:**
```php
// Controller
class PayrollController extends Controller
{
    public function generate(GeneratePayrollRequest $request)
    {
        $payroll = $this->service->calculate(
            $request->validated(),
            $request->user()
        );
        return new PayrollResource($payroll);
    }
}

// Service
class PayrollCalculatorService
{
    public function calculate(array $data, User $user): Payroll
    {
        // Complex calculation logic
    }
}
```

**Examples:**
- `PayrollCalculatorService` - Payroll calculations
- `Pph21TerService` - Tax calculations
- `BpjsCalculationService` - BPJS calculations
- `NotificationService` - Notifications
- `AuditLogService` - Audit logging

**Consequences:**

**Positive:**
- Clean, focused controllers
- Reusable business logic
- Easier to test services
- Single source of truth for calculations

**Negative:**
- More files to maintain
- Indirection can be confusing initially
- Need to understand service layer pattern

---

## 🎯 ADR-007: API Versioning Strategy

**Status:** ✅ Accepted
**Date:** March 15, 2026
**Deciders:** Development Team

### Context
API versioning approach for mobile apps. Options:
- URL-based versioning (`/api/v1/resource`)
- Header-based versioning (`Accept: application/vnd.api.v1+json`)
- No versioning (breaking changes require new API)

### Decision
**Chose URL-based versioning** with path prefix

**Rationale:**
- **Explicit:** Version visible in URL
- **Simple:** Easy to implement and understand
- **Cachable:** Different versions can have different cache keys
- **Clear:** Mobile developers know which version they're using

**Implementation:**
```php
// routes/api.php
Route::prefix('v1')->group(function () {
    Route::get('/members', [CooperativeMemberApiController::class, 'index']);
    Route::post('/members', [CooperativeMemberApiController::class, 'store']);
});
```

**Consequences:**

**Positive:**
- Clear version separation
- Easy to deprecate old versions
- Better cache control
- Simpler for mobile developers

**Negative:**
- Need to maintain multiple versions (eventually)
- Route definitions more verbose

**Future:**
- Add header-based versioning for internal APIs
- Consider GraphQL for flexible versioning

---

## 🎯 ADR-008: Soft Deletes vs Hard Deletes

**Status:** ✅ Accepted
**Date:** March 20, 2026
**Deciders:** Development Team

### Context
Data deletion strategy. Options:
- Hard deletes (permanently remove data)
- Soft deletes (mark as deleted)

### Decision
**Chose Soft Deletes** for most models

**Rationale:**
- **Audit Trail:** Preserve data for compliance
- **Recoverability:** Can restore accidentally deleted records
- **Reporting:** Historical reports need old data
- **Compliance:** Indonesian regulations require data retention

**Implementation:**
```php
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use HasFactory, HasUuids, SoftDeletes;
    // deleted_at column added automatically
}
```

**Consequences:**
- Need to query with `whereNull('deleted_at')` or use `withTrashed()`
- Database grows larger over time
- Need cleanup jobs for old deleted records

---

## 🎯 ADR-009: TypeScript vs JavaScript

**Status:** ✅ Accepted
**Date:** February 26, 2026
**Deciders:** Development Team

### Context
Frontend language choice. Options:
- JavaScript (simpler, faster)
- TypeScript (type-safe)

### Decision
**Chose TypeScript with strict mode**

**Rationale:**
- **Type Safety:** Catch bugs at compile time, not runtime
- **Better IDE Support:** Autocompletion, refactoring tools
- **Self-Documenting:** Types act as inline documentation
- **Team Scale:** More developers = more value from types
- **Confidence:** Fewer runtime errors in production

**Consequences:**

**Positive:**
- Fewer runtime errors
- Better developer experience
- Safer refactoring
- Self-documenting code

**Negative:**
- Initial setup more complex
- Learning curve for JavaScript developers
- Compilation step required
- Type definitions need maintenance

---

## 🎯 ADR-010: Tailwind CSS v4 vs v3

**Status:** ✅ Accepted
**Date:** February 26, 2026
**Deciders:** Development Team

### Context
CSS framework version choice. Options:
- Tailwind CSS v3 (stable, proven)
- Tailwind CSS v4 (latest, beta)

### Decision
**Chose Tailwind CSS v4** (latest version as of Feb 2026)

**Rationale:**
- **New Features:** Native CSS nesting, @layer support
- **Better Performance:** Oxide compiler (Rust-based, 10x faster)
- **Smaller Bundle Size:** Tree-shaking of unused utilities
- **Future-Proof:** Latest features and improvements

**Consequences:**

**Positive:**
- Faster build times
- Smaller CSS bundles
- Modern CSS features
- Better developer experience

**Negative:**
- Beta software (potential bugs)
- Less documentation/examples available
- Some plugins may not be compatible yet

---

## 🎯 ADR-016: Transactional Notification Outbox and CI Contract Gates

**Status:** ✅ Accepted
**Date:** May 16, 2026
**Deciders:** Engineering

### Context
Notification delivery and API contract drift were still operational risks. Push delivery failures were only logged, OpenAPI snapshots lived outside the repository, and CI did not enforce an explicit coverage threshold.

### Decision
Use a database-backed transactional notification outbox with a scheduled retry command, bind swappable service contracts through `App\Contracts`, version `docs/openapi.json`, and enforce OpenAPI drift plus parallel coverage gates in CI.

### Consequences

**Positive:**
- Notification delivery can retry independently from domain transactions.
- Failed notification outbox rows are visible in health and metrics dashboards.
- Mobile API contract changes are reviewed through `docs/openapi.json`.
- CI blocks pull requests that drift the API snapshot or drop coverage below the agreed threshold.

**Trade-off:**
- The scheduler and queue worker must be active in production for retry latency to stay near the configured interval.

---

## 🎯 ADR-017: Production Operations Automation

**Status:** ✅ Accepted
**Date:** May 17, 2026
**Deciders:** Engineering

### Context
Production readiness still needed explicit retention, backup, error traceability, and a repeatable deployment entrypoint. Without these, operators would rely on manual cleanup, manual database exports, and ad hoc SSH deployment steps.

### Decision
Add scheduled Laravel commands for operational retention and database backups, include `request_id` in API error envelopes using the existing correlation id middleware, and provide a manual GitHub Actions deployment workflow backed by `bin/deploy.sh`.

### Consequences

**Positive:**
- Log and audit retention are configurable through environment variables.
- Database backups can run from the scheduler and prune old artifacts.
- API errors can be correlated with logs using `request_id` / `X-Correlation-ID`.
- Deployment has a repeatable command sequence for dependencies, build, migration, cache optimization, and queue restart.

**Trade-off:**
- Production still needs external storage, scheduler, SSH secrets, and backup restore drills configured outside the application repository.

---

## 🎯 ADR-018: Payroll Generation Boundary and Payroll Status Enums

**Status:** ✅ Accepted
**Date:** June 3, 2026
**Deciders:** Engineering

### Context
M3 P0 review found payroll generation orchestration living directly in `PayrollController::generate`, plus repeated payroll status strings across controller/model/service paths. Payroll generation is financial domain behavior and needs stronger transactional and testing boundaries.

### Decision
Move regular payroll generation into `PayrollGenerationService`, keep controller responsibilities limited to HTTP validation/redirects, wrap generation in a database transaction, and use payroll-domain enums for touched status values.

### Consequences

**Positive:**
- Payroll generation is easier to test independently from Inertia routing.
- Duplicate generation for the same employee and period remains idempotent.
- Payroll status values have a typed source of truth in `PayrollStatus` and `PayrollApprovalStatus`.
- Future payroll generation variants can reuse the service boundary.

**Trade-off:**
- Existing model status casts remain string-based for compatibility, so enum adoption is incremental rather than complete.

---

## 🎯 ADR-019: Idempotency Keys and API Timing Headers

**Status:** ✅ Accepted
**Date:** June 3, 2026
**Deciders:** Engineering

### Context
Mobile clients can retry financial write requests during unstable connections. Without idempotency, repeated loan applications, payment proof uploads, POS transactions, or payment charges can create duplicate records. Architecture targets also cite p95 latency, but API responses did not expose request duration.

### Decision
Selected financial write API routes use an `Idempotency-Key` header through `EnsureIdempotentWrite`. Matching repeat requests replay the original JSON response, while the same key with a different payload returns `409 CONFLICT`. API responses also include `X-Response-Time-Ms` and log timing metadata with request id, method, route, status, and duration.

### Consequences

**Positive:**
- Mobile retries can be made safely for covered financial write operations.
- Duplicate writes are prevented without changing existing controller/service contracts.
- API latency can be collected from headers/logs and aligned with the p95 target.

**Trade-off:**
- Idempotency state currently uses cache storage with a 24-hour retention window, so production cache persistence affects replay availability.

---

## 🎯 ADR-020: Tax Rules as Data and P2 Smoke Coverage

**Status:** ✅ Accepted
**Date:** June 3, 2026
**Deciders:** Engineering

### Context
M3 P2 review noted that PPh21 parameters should not remain permanent code constants because PTKP values, progressive layers, effective periods, and regulation references can change. P2 also called for early static analysis and smoke coverage, but PHPStan/Larastan and browser E2E runners are not installed in the project dependencies.

### Decision
Store PPh21 rule parameters in `tax_rules` with effective date windows and seed the current default rule. `Pph21TerService` resolves the active rule for the requested payroll period and falls back to the default rule if the table is not available yet. Add `phpstan.neon` as the initial static analysis config, while keeping dependency installation pending explicit approval. Use PHPUnit smoke coverage for the member loan API to cooperative admin review path until a browser E2E runner is approved.

### Consequences

**Positive:**
- Payroll tax calculation can adapt to regulation changes through data and seed updates.
- Payroll calculation records expose the tax rule code/reference used by the service.
- P2 smoke coverage protects a high-value mobile-to-admin cooperative flow without adding dependencies.
- Static analysis has a baseline config ready for Larastan/PHPStan adoption.

**Trade-off:**
- Static analysis cannot run in CI until PHPStan/Larastan is added to `require-dev`.
- Browser-level E2E remains pending because no browser test runner is installed.

---

## 🔮 Future Decisions (Pending)

### ADR-011: Payment Gateway Provider
**Status:** ⏳ Pending (Phase 4)
**Options:** Midtrans vs Xendit vs Stripe
**Timeline:** July 2026

### ADR-012: Mobile App Framework
**Status:** ⏳ Pending (Phase 3)
**Options:** Flutter vs React Native vs Kotlin Native
**Timeline:** May 2026

### ADR-013: Real-time Updates
**Status:** ⏳ Pending (Phase 5)
**Options:** WebSocket vs Server-Sent Events vs Polling
**Timeline:** Q4 2026

### ADR-014: Caching Strategy
**Status:** ⏳ Pending
**Options:** Redis vs Memcached vs Laravel Cache
**Timeline:** When traffic increases

---

## 📊 Decision Template

For future architectural decisions, use this template:

```markdown
## ADR-XXX: [Decision Title]

**Status:** ⏳ Proposed | ✅ Accepted | ❌ Rejected
**Date:** [Date]
**Deciders:** [Who made the decision]

### Context
[What is the issue or problem?]
[What are the constraints?]
[What are the options?]

### Decision
[What did we decide?]
[Why did we choose this option?]

### Consequences
**Positive:**
- [Benefit 1]
- [Benefit 2]

**Negative:**
- [Drawback 1]
- [Drawback 2]

**Mitigation:**
- [How we address the drawbacks]
```

---

## 🔄 Decision Review Process

### **When to Review Decisions:**
- Every 6 months
- Major technology changes
- Performance issues
- Security concerns
- Team feedback

### **How to Reverse Decisions:**
1. Document reasons for reversal
2. Get team consensus
3. Create migration plan
4. Update ADR status
5. Implement changes

---

## 🎯 ADR-021: Google SSO dengan Socialite, Social Accounts, dan Admin Validation

**Status:** ✅ Accepted
**Date:** June 7, 2026
**Deciders:** Engineering

### Context
Kojayaku butuh login yang familiar untuk anggota tanpa password baru, tetapi tidak boleh otomatis menganggap semua pengguna Google sebagai anggota aktif. Tanpa kontrol yang jelas, akun Gmail yang salah ketik atau duplikat bisa membuat akses anggota yang sensitif terbuka sebelum Admin Koperasi memvalidasi data.

### Decision
- Pakai `laravel/socialite` untuk Google OAuth.
- Simpan identitas provider di tabel `social_accounts` (bukan kolom di `users`) untuk konsistensi multi-provider di masa depan.
- `cooperative_members` memakai `validation_status` dengan nilai `PENDING`, `PENDING_VALIDATION`, `ACTIVE`, `REJECTED`, `REVISION`, field final approval `validated_at`, `validated_by`, `validation_notes`, serta field verifikasi Admin Koperasi `admin_validated_at`, `admin_validated_by`, `admin_validation_notes`.
- Validasi calon anggota memakai dua tahap: Admin Koperasi melakukan verifikasi awal, lalu Pengurus Koperasi atau System Admin melakukan approval final sebelum role `Anggota` diberikan.
- Email Google dicocokkan lowercase, hanya untuk email dengan `email_verified = true`. Konflik provider_id ditolak dengan audit event.
- Redirect pasca-login dan pasca-onboarding mengikuti aturan prioritas di `docs/google_sso.md` Bagian 9.
- Aktifkan Google SSO hanya bila `GOOGLE_SSO_ENABLED=true` agar rollout aman.

### Consequences

**Positive:**
- Login anggota familiar dan cepat, mengurangi beban admin untuk pembuatan akun manual.
- Tabel `social_accounts` siap jika nanti ada provider lain tanpa migrasi besar.
- Validasi berlapis membuat Admin Koperasi dapat menyaring data awal sementara Pengurus Koperasi/System Admin menjadi gate akhir sebelum akses fitur finansial.
- Audit log memberi jejak untuk setiap login, linking, dan konflik.

**Trade-off:**
- Tambah satu paket Composer (`laravel/socialite`) ke dependency.
- Perlu update `Login.vue` dan `MemberPortalController` agar konsisten dengan aturan redirect baru.
- Rollout produksi harus bertahap lewat `GOOGLE_SSO_ENABLED` agar admin siap memvalidasi calon anggota baru.

---

## 🎯 ADR-007: POS Platform Foundation (Phase 0–6)

**Status:** ✅ Accepted
**Date:** June 13, 2026
**Deciders:** Development Team

### Context
Koperasi membutuhkan ekosistem POS yang tidak hanya memproses penjualan, tetapi juga mendukung split payment, retur, void dengan persetujuan, kredit anggota, multi-location inventory, laporan, shift kasir, dan kemampuan offline.

### Decision
Kami membangun **POS 6 fase** yang masing-masing berdiri sendiri tapi saling terintegrasi:

- **Phase 0 – Polishing**: gambar produk, diskon per item, validasi qty, kembalian tunai, dan cetak receipt.
- **Phase 1 – Operational Hardening**: split payment, retur (restock + refund), void request dengan approval berjenjang (`pos_void_requests`), serta filter histori transaksi.
- **Phase 2 – Member Engagement**: kredit anggota (`cooperative_members.outstanding_balance`/`credit_limit`/`credit_term_days`), pembayaran cicilan anggota (`pos_member_credit_payments`), poin otomatis per transaksi, dan visibilitas transaksi khusus anggota via API member-self-service.
- **Phase 3 – Multi-Location Inventory**: lokasi stok (`pos_inventory_locations`), stok per lokasi (`pos_inventory_stocks`), penerimaan barang (RCP), transfer antar lokasi (TRF), dan stock opname (OPC) dengan alur draft → review → approved.
- **Phase 4 – Reporting & Analytics**: laporan harian/bulanan dengan filter produk/kasir/metode/payment, top produk/anggota/kasir, tren harian, dan ekspor CSV serta PDF menggunakan DomPDF.
- **Phase 5 – Shift, Closing & Journals**: shift kasir (`pos_cashier_shifts`) dengan `expected_cash` vs `closing_cash`, daily closing (`pos_daily_closings`) yang mengunci hari, dan auto-posting ke `cooperative_ledger_entries` (POS_SALE/POS_COGS/POS_RETURN/POS_MEMBER_CREDIT/POS_SHIFT_DIFF/POS_DAILY_CLOSING).
- **Phase 6 – Offline Sync**: queue idempotent (`pos_sync_requests` dengan `idempotency_key` UNIQUE), endpoint `/api/v1/pos/sync/{catalog,enqueue,process,batch,status}`, replay response untuk sync duplikat, dan client-side `useOfflinePos` composable yang memanfaatkan localStorage + backoff.

### Consequences

**Positive:**
- POS siap untuk koperasi dengan banyak toko, kasir shift, dan keterbatasan jaringan.
- Idempotency key memastikan penjualan offline yang disinkronkan ulang tidak membuat transaksi ganda.
- Laporan dan jurnal koperasi terotomasi, mengurangi rekonsiliasi manual.
- Member credit + poin terikat langsung ke API member-self-service, sehingga anggota Kojayaku bisa melihat status sendiri.

**Trade-off:**
- Penambahan banyak tabel baru membutuhkan migrasi bertahap (lihat `database/migrations/2026_06_13_*`).
- Fitur offline mengandalkan endpoint RESTful + token, sehingga client perlu login ulang saat online.
- Stock opname butuh peran supervisor (`manage_pos_products`) agar tidak bisa disetujui kasir yang sama.

---

## 🎯 ADR-022: POS Accounting Decision — cooperative_ledger_entries Sebagai Sumber Posting Sementara

**Status:** ✅ Accepted
**Date:** June 13, 2026
**Deciders:** Engineering

### Context

POS Phase 0–6 (lihat ADR-007) mengirim uang, piutang anggota, HPP, retur, dan selisih kas ke `cooperative_ledger_entries`. Audit putaran kedua menemukan tiga keputusan yang harus dibuat eksplisit sebelum POS dipakai operasional:

- `cooperative_ledger_entries` adalah tabel anggota. Bagaimana penjualan non-anggota dicatat tanpa menyalahi model anggota?
- Kontrak lama `POS_RETURN` (`credit = $amount` ke ledger anggota) bentrok dengan kontrak akuntansi baru (debit kontra-revenue). Tidak mungkin memilih keduanya tanpa dokumentasi.
- Void hanya menghapus status transaksi dan me-restore stok, tanpa `*_REVERSAL` entry, sehingga laporan historis tidak bisa membedakan transaksi yang di-cancel dan transaksi yang masih utuh.
- Saat ini, entry `POS_SALE/COGS/MEMBER_CREDIT` hanya credit/debit satu sisi (tidak ada debit cash atau credit persediaan), sehingga belum bisa disebut jurnal akuntansi lengkap.

### Decision

POS tetap memakai `cooperative_ledger_entries` sebagai **sumber posting ledger POS sementara** dengan aturan berikut. ADR ini tidak mengklaim POS sudah menjadi jurnal akuntansi lengkap.

#### 1. `cooperative_member_id` nullable, tidak ada “system member”

- Kolom `cooperative_ledger_entries.cooperative_member_id` dibuat nullable (lihat migrasi `2026_06_13_000008_make_ledger_member_nullable_for_pos`) dengan branch eksplisit untuk SQLite, MySQL/MariaDB, dan PostgreSQL.
- Penjualan, retur, void, dan shift difference untuk non-anggota tetap diposting dengan `cooperative_member_id = null` dan `ledger_scope = 'POS'`. Laporan koperasi memfilter `ledger_scope` sehingga entry tanpa anggota tidak ikut dalam SHU/ledger anggota.
- Tidak ada anggota dummy “system member”. Membuat anggota fiktif akan mengotorkan laporan anggota dan SHU.

#### 2. Kontrak `POS_RETURN`: dual entry

- `POS_RETURN` tetap memakai kontrak lama: `credit = $amount` ke `cooperative_member_id` anggota. Ini konsisten dengan `POS_MEMBER_CREDIT_PAYMENT` dan anggota payment history.
- Tambahan `POS_RETURN_REVERSAL`: `debit = $amount`, `cooperative_member_id = null`. Entry ini adalah kontra-revenue akuntansi agar laporan revenue tidak ikut double-count dengan member credit.
- Migrasi `Sprint2BusinessCriticalFlowsTest` lama yang mengharapkan `credit = 20000` tetap valid. Test baru `PosSprint5JournalConsistencyTest::test_return_posts_credit_to_member_ledger_and_contra_revenue` memvalidasi kedua entry.
- Batasan: `POS_RETURN_REVERSAL` tidak boleh dipakai untuk rekonsiliasi per akun sampai ada chart-of-accounts; untuk saat ini, ini hanya penanda untuk net_sales.

#### 3. Kontrak void: 3 entry `*_REVERSAL`

`PosJournalPostingService::postVoidReversal()` menulis tiga entry untuk satu transaksi void:

| Entry | Member | Debit | Credit | Tujuan |
| --- | --- | --- | --- | --- |
| `POS_SALE_REVERSAL` | anggota/null (menyesuaikan sale asli) | total_amount | 0 | Batalkan `POS_SALE` |
| `POS_COGS_REVERSAL` | null | 0 | snapshot_cogs | Batalkan `POS_COGS` (HPP kembali ke persediaan) |
| `POS_MEMBER_CREDIT_REVERSAL` | anggota | 0 | member_credit_amount | Batalkan piutang anggota + kurangi `outstanding_balance` |

- Semua reversal idempotent per source (lihat `firstOrCreateEntry`), sehingga approve void yang diulang tidak membuat entry ganda.
- `PosTransactionService::approveVoid()` memanggil `postVoidReversal()` dalam transaksi DB yang sama dengan restock dan update status.

#### 4. Batasan scope

- **Bukan** jurnal akuntansi lengkap: tidak ada debit kas/persediaan/piutang ke akun COA eksplisit. POS hanya menandai debit/credit per entry, belum merepresentasikan akun.
- **Bisa direkonsiliasi** untuk: gross sales (POS_SALE), COGS (POS_COGS), piutang anggota (POS_MEMBER_CREDIT), retur anggota (POS_RETURN + POS_RETURN_REVERSAL), void (3 reversal), dan selisih kas (POS_SHIFT_DIFF).
- **Tidak** bisa direkonsiliasi (untuk saat ini): debit kas/QRIS/transfer/bank, credit persediaan dari COGS, dan pencatatan piutang non-anggota.
- COGS memakai snapshot `pos_transaction_items.cost_price` (lihat `PosJournalPostingService::postCogs()`), bukan harga produk saat ini, sehingga laporan historis tidak bergeser saat harga beli berubah.

#### 5. Migrasi data historis

- Tidak ada migrasi data untuk entry `cooperative_ledger_entries` lama. Entry baru POS mengikuti kontrak di atas; entry lama tetap utuh.
- Jika ke depan perlu migrasi debit/credit untuk entry baru (mis. `POS_SALE` jadi debit cash + credit revenue), lakukan ADR lanjutan, bukan update diam-diam.

### Consequences

**Positive:**
- Kontrak `POS_RETURN` jelas dan stabil: `POS_RETURN` untuk ledger anggota, `POS_RETURN_REVERSAL` untuk net_sales. Tidak ada lagi dual-interpretasi antara test lama dan baru.
- Void dapat diaudit: laporan bisa memfilter `*_REVERSAL` untuk membatalkan efek transaksi yang void.
- Penambahan nullable FK tidak mengotorkan data anggota. Tidak ada “system member” palsu.
- Migrasi driver-eksplisit membuat deployment SQLite (test), MySQL/MariaDB, dan PostgreSQL (dev/prod) sama-sama aman.
- COGS snapshot memastikan laporan tidak bergeser saat harga produk berubah.

**Trade-off:**
- Entry POS masih satu sisi debit/credit per row, sehingga belum cukup untuk laporan keuangan formal (neraca, laba rugi per akun).
- Rekonsiliasi kas/QRIS/transfer/persediaan saat ini dilakukan di luar ledger, oleh daily closing.
- Penambahan dua enum entry baru (`POS_RETURN_REVERSAL`, `POS_*_REVERSAL`) menambah cardinality `entry_type`; report builder perlu mengenali prefix `*_REVERSAL` agar tidak ikut di gross_sales.

**Mitigasi:**
- Report builder koperasi perlu mengikuti `ledger_scope = 'POS'` dan skip entry `*_REVERSAL` dari gross_sales (cek `PosSalesReportService`).
- ADR ini akan dievaluasi ulang saat fase accounting penuh dimulai; jika saat itu ada modul chart-of-accounts dedicated, ADR baru akan menambah/menggantikan keputusan ini, bukan tumpang tindih.
- Operational runbook perlu menyebutkan: `cooperative_member_id` boleh null untuk scope POS, dan jangan membuat anggota “system” untuk menutupi ini.

---

## 🎯 ADR-023: Cooperative Notification Activation via Dispatcher (Database Channel)

**Status:** ✅ Accepted
**Date:** July 1, 2026
**Deciders:** Engineering

### Context

The cooperative roles (Anggota, Admin Koperasi, Manajer Koperasi, Pengurus Koperasi) are the core users of KojayaPro/Kojayaku, yet several core workflows emitted no notifications despite a mature dispatcher and bell UI already existing:
- Membership validation/approval (`MemberValidationService`, `MemberOnboardingSubmitService`)
- POS sale & void (`PosTransactionService`) — only coffee orders notified
- Savings withdrawal (`SavingsWithdrawalService`)
- Points earn/redeem/expire & reward redemption status (`PointService`)
- Loan writeOff & restructure (`LoanService::writeOff`, `LoanRestructureService`)

Two `type` strings (`App\Notifications\DatabaseNotification`, `App\Notifications\CooperativeDatabaseNotification`) were written to the `notifications` table without matching class files, and the bell's unread count was not shared via Inertia (requiring an extra XHR on first paint).

### Decision

- Extend the existing `CooperativeNotificationDispatcher` (not Laravel Events — consistent with ADR-016) with domain methods for every uncovered workflow transition, each wrapped in `DB::afterCommit()` and protected by `deduplication_key` for idempotency.
- Inject the dispatcher into the previously-unwired services (`MemberValidationService`, `MemberOnboardingSubmitService`, `PosTransactionService`, `SavingsWithdrawalService`, `PointService`, `LoanRestructureService`).
- Use the **database channel only** (bell) for this activation; email/WhatsApp/FCM outbox enqueue is intentionally NOT added for these events (channel expansion deferred).
- Materialize the two ghost notification classes (`DatabaseNotification`, `CooperativeDatabaseNotification`) so the polymorphic `type` column hydrates cleanly.
- Share `notifications.unreadCount` via `HandleInertiaRequests` (lazy closure) and seed the bell's initial badge from it; accelerate bell polling from 30s to 10s. Real-time push (WebSocket/SSE) remains deferred per ADR-013.

### Consequences

**Positive:**
- Anggota, Admin, Manajer, and Pengurus now receive timely bell notifications for every cooperative transaction transition (approval tasks for staff, status updates for members).
- Bell badge renders instantly on first paint (no empty flash) while still refreshing via 10s polling.
- Deduplication keeps notification volume safe even for high-frequency point earnings from POS.
- No new dependencies introduced.

**Trade-off:**
- 10s polling increases request frequency 3x; acceptable until a real-time layer (ADR-013) is adopted.
- DB-channel only means members without an active web session only see notifications on next login; external channels remain a future activation.

---

## 🎯 ADR-024: Member PII Encryption dan Blind Index Bertahap

**Status:** ✅ Accepted
**Date:** July 11, 2026
**Deciders:** Engineering

### Decision

Member identity number, NPWP, dan nomor rekening ditulis ke kolom encrypted (`*_enc`) dan HMAC blind index (`*_bidx`) untuk data baru. Model tetap melakukan dual-read terhadap kolom plaintext legacy selama backfill, sementara exact-match search memakai blind index dan kolom encrypted disembunyikan dari serialisasi.

Backfill dijalankan eksplisit melalui `members:backfill-sensitive-data --chunk=250`; plaintext legacy tidak dihapus otomatis oleh migration. Penghapusan plaintext memerlukan verifikasi checksum, backup, dan persetujuan deployment terpisah.

Kunci blind index memakai `PII_BLIND_INDEX_KEY` dari secret manager; `APP_KEY` hanya fallback lokal/testing. Hash memasukkan `PII_BLIND_INDEX_VERSION` (default `v1`) agar rotasi key/index dapat dilakukan melalui backfill terkontrol.

### Consequences

- Data baru tidak menyimpan nilai PII plaintext.
- Pencarian exact dapat dilakukan tanpa LIKE terhadap ciphertext.
- Deployment aman terhadap data legacy karena read fallback dan backfill checkpointable.
- Key rotation dan penghapusan kolom legacy tetap menjadi langkah operasional berikutnya.

---

## 🎯 ADR-025: Member Mutation Command Separation dan Legacy Status Preflight

**Status:** ✅ Accepted
**Date:** July 11, 2026
**Deciders:** Engineering

### Decision

Generic member profile update hanya boleh mengubah profile fields non-sensitive. PII write, account linking, dan lifecycle transition memakai action/endpoint terpisah dengan permission atau transition guard masing-masing. Export organisasi non-global tanpa `organization_id` ditolak, bukan diperlakukan sebagai global scope.

Legacy lifecycle rows diaudit melalui `members:audit-status-consistency` dan diperbaiki secara idempoten hanya melalui `members:backfill-status-consistency --apply` setelah backup dan review report.

### Consequences

- Status tidak dapat berubah melalui mass-assignment profile atau API generic update.
- PII yang tidak dikirim tetap preserved; explicit clear hanya tersedia pada dedicated PII action.
- CI tetap gagal pada generated drift, tetapi seluruh evidence checks tetap dieksekusi untuk diagnosis.
- Data legacy yang belum konsisten terlihat sebelum strict active gate ditegakkan.

## 🎯 ADR-026: Document 04 Organization Authorization dan App-Specific Token Cutover

**Status:** ✅ Accepted
**Date:** July 15, 2026
**Deciders:** Engineering

### Context

Review Document 04 menemukan dua jalur operasional yang belum lengkap: member
existing tanpa `user_id` berhenti pada `manual_member_link_required`, dan token
legacy dengan ability wildcard/combined tidak memiliki kontrak rotasi yang
eksplisit. Dokumentasi lama juga masih menyebut wildcard admin sebagai profil
yang didukung.

### Decision

- Account linking memakai endpoint dedicated untuk exact-email candidate lookup
  yang dibatasi ke organization anggota, hanya mengembalikan user terverifikasi
  yang belum tertaut, lalu memakai endpoint link transactional dengan controlled
  reason code. Generic create/edit tetap tidak menerima `user_id`.
- `POST /api/token/rotate` menerima `app` hanya jika token legacy unsafe dan
  membutuhkan salah satu profile `member`, `ess`, `technician`, atau `admin`.
  Token dengan metadata atau legacy profile yang aman wajib mempertahankan
  profile-nya; pemilihan app tidak menambah permission.
- Metadata `token_app` dan `token_version` menjadi bagian dari response rotasi;
  ability baru selalu dihitung dari permission user saat ini. Wildcard tidak
  diterbitkan oleh issuer baru.
- Cooperative tetap menjadi domain aktif Document 04. Role ERP/PT KBU,
  finance/HR workflow, dan Document 05 tetap deferred.

### Consequences

- Operator memiliki jalur aman untuk menyelesaikan existing member tanpa broad
  user directory atau email-only auto-link.
- Unsafe legacy tokens tidak dapat diputar diam-diam ke profile lain dan harus
  melewati keputusan app yang eksplisit.
- Client mobile perlu mengirim `app` hanya saat menerima error bahwa legacy
  token membutuhkan explicit application rotation; client tidak boleh meminta
  wildcard abilities.

---

## 🎯 ADR-027: Document 05 Audit Context, Bounded Pagination, dan Response Contracts

**Status:** READY FOR INDEPENDENT REVIEW
**Date:** July 15, 2026
**Deciders:** Engineering

### Context

Audit events emitted from HTTP requests, queued jobs, scheduled commands, and
domain services could derive actor data from ambient authentication state. API
pagination also had several local parsers with different behavior for malformed
or oversized values, while selected endpoints returned raw Eloquent models.

### Decision

- Audit writes accept an explicit AuditContext containing actor, roles,
  organization, correlation ID, source, and request metadata. Domain and CLI
  operations pass their actor/source explicitly.
- Audit persistence is mandatory for security-sensitive lifecycle events
  (export, PII operations, account linking, token/access changes, and
  financial state transitions). The operation fails or rolls back when its
  required audit write fails. Best-effort telemetry is limited to
  non-authoritative metrics and is not used as the audit record.
- Audit redaction recursively removes sensitive values by field name,
  including nested crypto, token, gateway, authorization, and bank-account
  payloads. Export audit events use requested/completed/failed lifecycle
  actions and retain only safe filter metadata.
- PaginationLimitResolver defines the API contract as default 15, minimum 1,
  maximum 50, malformed input falling back to 15, with 100 reserved for the
  documented administrative dues surface.
- Sensitive paginated API responses use explicit Resources or DTO-style
  allowlists. Member invoices and cooperative payments no longer return raw
  Eloquent paginator/model serialization.
- Project finance transaction limits and recent notification limits use the
  same resolver with endpoint-specific defaults and ceilings. Static checks
  only prohibit raw request-derived pagination; runtime tests exercise the
  routes.
- Member/access revocation deletes tokens and writes the authoritative audit
  event in one database transaction. Audit failure is monitored through the
  application log and is never retried through the same audit sink.
- Sensitive export files follow requested/completed/failed lifecycle events,
  include a safe checksum after creation, and are deleted when mandatory
  completion audit or response construction fails. The historical export event
  remains best effort after authoritative completion.
- OpenAPI response schemas for members, loans, invoices, cooperative payments,
  and payment batches are generated from explicit resource contracts rather
  than the generic success envelope.

### Consequences

- Background and domain audit records no longer depend on whichever user
  happens to be present in the current request context.
- Audit consumers must handle lifecycle events as intent and outcome events;
  the historical successful member export event remains as a compatibility
  alias.
- New list endpoints must use the shared resolver and explicit response
  contract tests.
- Full-suite and external database verification remain independent review
  responsibilities for this branch.

## 📚 References

- [Laravel Documentation](https://laravel.com/docs)
- [Inertia.js Documentation](https://inertiajs.com/)
- [Vue 3 Documentation](https://vuejs.org/)
- [Tailwind CSS Documentation](https://tailwindcss.com/)
- [PostgreSQL Documentation](https://www.postgresql.org/docs/)

---

## 🎯 ADR-028: Member Store Credit Ledger — Signed BIGINT Balance & FIFO Debt-Age

**Status:** ✅ Accepted
**Date:** July 19, 2026
**Deciders:** Development Team

### Context

The cooperative needs an account balance members can use to pay for POS
purchases, including authorized staff (delegate) purchases. The system must
guarantee money correctness under concurrency, prevent overspend beyond a per
member credit limit, and keep an immutable audit trail.

### Decision

1. Represent money as a **signed BIGINT whole-Rupiah** balance on
   `member_store_accounts`, even though the rest of the cooperative/POS domain
   uses `decimal(15,2)`. Whole-Rupiah avoids float entirely and matches the
   product requirement; conversion happens only at the POS boundary.
2. Make the ledger the source of truth. A single service
   (`StoreCreditLedgerService`) mutates the cached balance inside a DB
   transaction with `lockForUpdate()`, writes an immutable entry, then asserts
   the cached balance equals the signed ledger sum.
3. Integrate as a new payment method (`MEMBER_STORE_ACCOUNT`) on the existing
   POS checkout — no parallel POS domain.
4. Enforce idempotency with DB unique constraints
   (`(account_id, idempotency_key)` and `(reference_type, reference_id,
   entry_type)`), plus the HTTP `Idempotency-Key` middleware.
5. Compute debt age with **FIFO allocation** (credits repay oldest purchase
   lots first) — an exact, traceable algorithm rather than an approximation.

### Consequences

- Money correctness is enforced at the model and service layers; PostgreSQL
  row-level locking prevents concurrent overspend (proven by a true
  multi-process concurrency test in the PostgreSQL Concurrency CI job).
- The ledger is append-only; corrections require new reversal/adjustment
  entries.
- Feature is additive; rollback drops four new tables and one payment option
  without affecting historical POS data.

---

## 🎯 ADR-029: Store Account Checkout Attribution Without Member Credentials

**Status:** READY FOR SENIOR REVIEW
**Date:** July 20, 2026
**Deciders:** Engineering

### Decision

- Member Store Account checkout is performed by an authorized cooperative
  cashier and never asks for a member password, delegate PIN, or checkout
  credential.
- `purchaser_name` is required for Store Account purchases. An optional
  `purchase_note` and registered delegate reference may be recorded.
- Ledger purchase and refund entries keep immutable purchaser and note
  snapshots, the cashier actor, transaction number, and timezone-aware
  occurrence time.
- Member summary and ledger views are owner-scoped by the authenticated active
  member and organization. The member portal is view-only.
- Public API `reference_type` values are stable identifiers, not PHP model
  class names.

### Consequences

- Cashiers receive only `cashier_store_credit`; account, limit, funding, and
  adjustment management remains with the existing administrative abilities.
- POS confirmation and failure handling remain atomic, including stock, POS,
  payment, balance, and ledger state.
- Android and web member clients can show who made a purchase and which
  cashier recorded it without exposing internal models or credentials.

---

## 🎯 ADR-030: Ubuntu Canonical Visual Baselines for UI Audit

**Status:** READY FOR SENIOR REVIEW
**Date:** July 23, 2026
**Deciders:** Engineering

### Decision

- Desktop screenshot baselines for the Playwright UI audit are canonical only
  when captured on the GitHub Actions Ubuntu 24.04 environment with the locked
  PHP, Node, Playwright, Chromium, locale, timezone, fixed clock, committed
  audit fonts, and isolated database.
- Host-local screenshots are advisory evidence for functional verification and
  must not replace the Linux baseline because text rasterization varies by OS.
- A baseline candidate must be reviewed for runtime health and page state, and
  two clean Ubuntu captures must have identical screenshot hashes before it is
  committed.
- CI compares against committed baselines and never updates them
  automatically.

### Consequences

- A visual mismatch caused only by a noncanonical local renderer cannot be
  resolved by increasing tolerance or masking text globally.
- Baseline changes remain visible in the pull request and require human review.
- The PR gate remains responsible for proving that the exact checked-out head
  compares successfully against the reviewed Linux baselines.

---

## 🎯 ADR-031: Admin Koperasi Phase 1 Operational Workspace

**Status:** READY FOR SENIOR REVIEW
**Date:** July 28, 2026
**Deciders:** Engineering

### Decision

- Admin Koperasi receives a role-specific, permission-filtered workspace for
  daily member, payment, and dues administration.
- Dashboard data uses organization-scoped, read-only queries and omits
  platform-wide ERP/POS/SHU aggregates from the Admin payload.
- Dues generation remains an explicit POST workflow; the dues index and
  dashboard remain read-only.
- Existing role experiences and domain workflows remain unchanged outside the
  touched Admin operational surfaces.

### Consequences

- Admin users see actionable work queues without links to unauthorized pages.
- Legacy tests and fixtures must provide an organization for non-global
  cooperative operators.
- Administrative activity history remains deferred until a lightweight,
  permission-safe read model is available.

*Last Updated: July 19, 2026*

## 🎯 ADR-032: Host-Isolated QA Sessions and Trusted Proxy Scheme

**Status:** READY FOR SENIOR REVIEW
**Date:** August 25, 2026
**Deciders:** Engineering

### Decision

- The web application trusts only the proxy addresses supplied through the
  `TRUSTED_PROXIES` configuration value; it does not trust arbitrary forwarded
  headers from the internet.
- QA uses an HTTPS application URL and a host-only, QA-specific database
  session cookie. A production deployment must use a different cookie name.
- The proxy chain must preserve the public host and `X-Forwarded-Proto` value
  through Nginx to PHP so Laravel can generate HTTPS URLs and redirects.

### Consequences

- The QA operator must verify the proxy address seen by PHP and configure it in
  the deployment environment before relying on forwarded HTTPS headers.
- Cloudflare and Nginx must keep authenticated and Inertia responses private
  and uncached.
- A missing or incorrect proxy environment value is detectable through the
  trusted-proxy regression test and header-only QA checks.

---

## 🎯 ADR-033: Database Seeding Architecture and Migration Safety Hardening

**Status:** ✅ Accepted
**Date:** August 28, 2026
**Deciders:** Engineering Team

### Context

Accidental execution of `php artisan db:seed` or destructive migration commands (`migrate:fresh`, `migrate:refresh`, `db:wipe`) in staging or production environments creates severe risks:
1. Production/staging financial ledger mutation, dues force-deletion, and dummy member generation.
2. Privileged admin user provisioning with predictable default passwords (`'password'`).
3. Accidental table drop or schema wipe during deployments.

### Decision

1. **Separation of Reference and Demo Seeders:**
   - Default `DatabaseSeeder` in production/staging contains ONLY deterministic, idempotent reference seeders (`TaxRuleSeeder`, `RolePermissionSeeder`, `LoanTypeSeeder`, `JobGradeSeeder`, `LeaveTypeSeeder`, `SalaryComponentTypeSeeder`, `WorkShiftSeeder`, `CooperativeReferenceSeeder`).
   - Demo fixture seeders (`CooperativeSeeder`, `AnggotaSeeder`, `DemoDataSeeder`, `InvoiceSeeder`, `CooperativeManagerRoleSeeder`) are isolated to `local` environments in `DatabaseSeeder`.
2. **Fail-Closed Environment Guards:**
   - All demo and test seeders implement explicit hard environment whitelist checks (`['local', 'testing', 'playwright']`) and throw a `\LogicException` if invoked in staging or production.
3. **Privileged User Bootstrap Separation:**
   - Removed all default-password admin user creation from `RolePermissionSeeder`.
   - Production and staging privileged administrator bootstrapping must use the explicit, secure `php artisan admin:create` command.
4. **Destructive Reset Removal & Collision Safety:**
   - Removed destructive ledger/dues wipe methods (`resetDemoSavingsForMember`).
   - Namespaced demo member identities (`DEMO-ANG-001`, `DEMO-KOP-001`) to prevent collision with real cooperative members.
5. **Laravel Native Prohibit Destructive Commands:**
   - Configured `DB::prohibitDestructiveCommands(! app()->environment('local', 'testing', 'playwright'))` in `AppServiceProvider`.

### Deployment Contract

| Environment | `migrate --force` | `db:seed` (Default / Generic) | `migrate:fresh` / `migrate:refresh` / `db:wipe` | Demo Seeders (`--class=...`) | Admin Bootstrap |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Production** | ✅ Allowed (Standard Deploy) | ⚠️ Not normal deploy; Safe reference-only | 🚫 FORBIDDEN (Prohibited by Laravel) | 🚫 FORBIDDEN (Throws `LogicException`) | Explicit `php artisan admin:create` |
| **Staging / QA** | ✅ Allowed (Standard Deploy) | ⚠️ Not normal deploy; Safe reference-only | 🚫 FORBIDDEN (Prohibited by Laravel) | 🚫 FORBIDDEN (Throws `LogicException`) | Explicit `php artisan admin:create` |
| **Testing / Playwright** | ✅ Allowed | ✅ Allowed (Reference-only by default) | ✅ Allowed (In-memory/isolated test DB) | ✅ Allowed (Invoked explicitly per test) | Factories or `admin:create` |
| **Local Development** | ✅ Allowed | ✅ Allowed (Seeds reference + demo fixtures) | ✅ Allowed | ✅ Allowed | Pre-seeded or `admin:create` |

---

## 🎯 ADR-034: Kojaya Backup & Disaster Recovery Safety V1

**Status:** ✅ Accepted
**Date:** August 29, 2026
**Deciders:** Engineering Team

### Context

Production operations require verifiable data protection, disaster recovery, and pre-deployment backup guarantees. Previous gaps included:
1. No mandatory pre-deployment backup gate.
2. Lack of cryptographic checksums and structured manifests.
3. Absence of in-line archive verification (`pg_restore --list`).
4. Absence of automated restore drill validation in CI.
5. Inadequate retention controls to protect against accidental backup deletion.

### Decision

1. **Native PostgreSQL Logical Backup Strategy:**
   - Production backups use `pg_dump --format=custom` (`-Fc`), enabling selective table inspection, table-level restore, and archive listing (`pg_restore --list`).
   - Backup execution is strictly read-only against the source database.
2. **Cryptographic Checksums & Manifests:**
   - Every backup generates a SHA-256 hash file (`.sha256`) and a versioned JSON manifest (`.json`) capturing environment, git commit SHA, database identity, server version, format, size, checksum, non-sensitive row count evidence, and off-site copy status.
   - Manifests and logs strictly exclude credentials, `APP_KEY`, API tokens, or secrets.
3. **Fail-Closed In-Line and Final Stored Verification:**
   - Backups are only marked valid if `pg_dump` succeeds, file size > 0, SHA-256 matches, in-line archive inspection succeeds, AND the final written storage artifact on primary disk is cryptographically verified (size, streaming SHA-256, and archive integrity).
4. **Mandatory Pre-Deployment Backup Gate & Provenance Fail-Closed:**
   - Integrated `php artisan backup:database --purpose=pre-deploy` into `bin/deploy.sh` before entering maintenance mode or applying code/database changes. Any backup failure immediately aborts deployment.
   - Pre-deploy backups in production/staging fail closed if exact Git commit SHA cannot be determined or if `BACKUP_ENABLED=false`.
5. **Storage Security & Public Disk Rejection:**
   - Primary and off-site backup disks must be private. Any disk configured as `public`, with public visibility, or rooted beneath `storage/app/public` or `public/` is strictly rejected.
6. **Provider-Neutral Off-Site Replication with Streaming SHA-256:**
   - Uses Laravel Filesystem disks (`local`, `s3`, `r2`, `minio`). Configurable fail-closed behavior via `BACKUP_REQUIRE_OFFSITE` (which cannot be silently overridden by absent CLI flags).
   - Replicated off-site bytes are cryptographically validated using stream hashing before recording `sha256_verified=true`.
7. **Verified-Backup Retention Architecture:**
   - Pruning defaults to dry-run preview (`backup:prune`). Actual deletion requires `--execute`.
   - Retention evaluates candidate backup integrity and guarantees that at least `min_keep` **verified valid** backups remain, preventing corrupt newest backups from causing pruning of the only valid older backup.
   - Enforces strict path validation against path traversal and public directories.
8. **Freshness & Health Monitoring:**
   - `php artisan backup:status` evaluates latest backup age based on authoritative `manifest.created_at` against SLA (default 26 hours) and requires full cryptographic metadata (`.json` and `.sha256`) to report healthy status.
9. **Automated CI Restore Drill with Disposable Source & Target:**
   - GitHub Actions CI executes real PostgreSQL backup and restore drills into ephemeral disposable databases (`kojaya_restore_source_*` and `kojaya_restore_target_*`) with fixture validation and cleanup.
10. **Empty Recovery Target Model for Production Disaster Recovery:**
    - Production recovery procedures restore exclusively into fresh empty recovery database instances before controlled cutover. Restoring over populated live databases is strictly prohibited.

### Consequences

- Deployments cannot proceed without a verified database backup and verified Git commit SHA provenance.
- Backups cannot be accidentally exposed via public storage disks or public URLs.
- Storage retention is safe, predictable, and cannot delete valid backups.
- Real restore capabilities are continuously validated in isolated CI with disposable databases.
- Follow-up work will implement Layer 4 continuous WAL archiving (pgBackRest) for Point-in-Time Recovery (PITR).

---

## 🎯 ADR-035: Sensitive Employee Document Private Storage and Authorized Download Boundary (SEC-P0-03)

**Status:** ✅ Accepted
**Date:** September 1, 2026
**Deciders:** Security & Core Engineering Teams

### Context

Previously, employee certificates (SIO K3, training licenses) and medical check-up (MCU) reports were uploaded to the `public` storage disk and generated direct `/storage/*` URLs. Because the `public/storage` symlink exposes files without web application authentication or authorization, any actor knowing or guessing the storage file path could access sensitive employee documents, medical records, and PII.

### Decision

1. **Private Filesystem Disk Isolation:**
   - Introduced a dedicated private filesystem disk `employee_documents` located at `storage_path('app/private/employee-documents')` with `'visibility' => 'private'`.
   - Global default disk `FILESYSTEM_DISK` and the public storage symlink (`public/storage`) remain unchanged for non-sensitive public assets (such as product images).
2. **Centralized Storage Service (`EmployeeDocumentStorage`):**
   - All write, replace, read, delete, and download operations for employee certificates (`certificates/{employeeId}/...`) and medical check-ups (`mcu/{employeeId}/...`) are routed exclusively through `App\Services\Security\EmployeeDocumentStorage`.
   - Strictly validates path ownership (`validateOwnedPath`) and safe filename regex (`^[a-zA-Z0-9_-]+\.[a-zA-Z0-9]+$`), disallowing path traversal (`..`), absolute paths, null bytes, and unauthorized directory prefixes.
   - Enforces a resilient replacement pattern with verified rollback safety, explicit presence tracking, and strict cleanup state transitions (`DocumentCleanupState`: `confirmed_present`, `confirmed_absent`, `unknown`):
     - **Independent Presence Tracking:** File presence is tracked strictly via disk existence (`exists() === true` => `ConfirmedPresent`, `exists() === false` => `ConfirmedAbsent`, `exists()` throws => `Unknown`), cleanly separating physical presence from content readability or non-zero size.
     - **Fail-Closed Public Cleanup:** If public presence is `ConfirmedPresent` or `Unknown`, cleanup is always attempted through `deleteFileFromDisk()`. Public cleanup is never assumed `ConfirmedAbsent` due to read errors, empty content, or missing evidence. A replacement never returns clean success while a public file remains present or unverified.
     - **Pre-Cleanup Integrity Evidence:** Captures non-zero byte size and cryptographic SHA-256 hash of the previous document before cleanup.
     - **Verified DB-Update Orphan Cleanup:** When the initial database update callback (`$onUpdateDb($newPath)`) fails, `deleteFileFromDisk($newPath)` is inspected. If `$newPath` deletion fails or is ambiguous, an explicit unresolved private orphan is reported while retaining the original database update exception as the root cause.
     - **Materialized Private Safety Copy:** For legacy-only previous files, materializes and verifies a private safety copy on `employee_documents` prior to public cleanup. If public cleanup fails or is unknown, the private safety copy is preserved so rollback does not depend on continued public availability.
     - **Mandatory Evidence for Rollback:** Compensating rollback (reverting DB to previous path) is permitted ONLY when trustworthy pre-cleanup evidence exists (`previousEvidence !== null`) and the old document copy is positively confirmed present, readable, non-empty (> 0 bytes), and matching the captured SHA-256 and byte-size evidence (`isConfirmedPresentAndReadable`).
     - **Verified Discarded File Removal:** Following successful DB rollback, new-file removal is verified using `deleteFileFromDisk()`. If new-file deletion fails or is ambiguous, an unresolved private orphan is surfaced explicitly.
     - **Data Loss Prevention:** If old-file existence is false, zero-byte, corrupted, or cannot be established, the system preserves the DB reference on the new path, retains the new private file, never deletes the only confirmed valid document, and surfaces the unresolved cleanup state.
     - If DB rollback callback itself fails, the new private file is preserved to prevent total document loss.
3. **Authorized API Download Endpoints:**
   - Added dedicated download endpoints:
     - `GET /api/employees/{employeeId}/certificates/{id}/document`
     - `GET /api/employees/{employeeId}/mcu/{id}/document`
   - Requires `auth:sanctum` and `ability:employee-documents:read`.
   - Scoped strictly to the employee's organization via `OrganizationScopeService`. Mismatched employee or child records return 404 (preventing resource enumeration).
4. **Hardened Web Signed Downloads:**
   - Web download routes (`download.certificate` and `download.mcu`) enforce signature validity, role/permission verification (`view_employee_all` or `view_employee_unit`), and organization scoping via `OrganizationScopeService` with 404 on mismatched records.
5. **API Resources & Frontend Alignment:**
   - `EmployeeCertificateResource` and `MedicalCheckupResource` remove direct `Storage::disk('public')->url(...)` (`'document_url' => null`), replacing it with `'has_document' => !empty($this->document_path)` and `'document_download_url' => route(...)`.
   - Vue components (`CertificateList.vue` and `McuList.vue`) and TS API clients perform authenticated blob downloads rather than opening unauthenticated `/storage/*` links.
6. **Safe, Idempotent Migration Command:**
   - Implemented `php artisan security:migrate-employee-documents-private` (`--execute`, `--cleanup`, `--force`).
   - Supports dry-run inspection by default, chunks records (including soft-deleted records via `withTrashed()`), verifies file size and SHA-256 checksums, isolates copy/verification and cleanup into distinct failure scopes (so cleanup exceptions never delete verified private targets), and detects unreferenced public orphans.

### Consequences & Operational Rollout States

The SEC-P0-03 remediation lifecycle progresses through six distinct operational states:
1. **Code Deployed; New Uploads Private:** The application code is deployed. All newly uploaded certificates and MCU files are stored exclusively on the private `employee_documents` disk.
2. **Legacy Fallback Active:** `EmployeeDocumentStorage` transparently resolves legacy public files for existing un-migrated records to maintain availability while preventing direct public URL exposure.
3. **Copy Migration Verified:** `php artisan security:migrate-employee-documents-private --execute` safely copies legacy files from `public` to `employee_documents` with cryptographic SHA-256 and byte-size verification.
4. **Public Cleanup Verified:** `php artisan security:migrate-employee-documents-private --execute --cleanup` removes verified public copies and confirms their complete absence from the public disk.
5. **Orphan Inventory Resolved:** Unreferenced public orphan files under `public/certificates` and `public/mcu` (including soft-deleted records accounted for via `withTrashed()`) are inventoried, inspected, and reconciled by operators.
6. **SEC-P0-03 Operationally Closed:** All legacy copies are removed, all orphans and missing files are resolved, and the migration command returns success with zero unresolved items.

---

## 🎯 ADR-036: Canonical Organization Isolation Foundation (SEC-P1-01)

**Status:** ✅ Accepted
**Date:** September 3, 2026
**Deciders:** Security & Core Engineering Teams

### Context

Kojaya operates as a multi-tenant ERP and cooperative management platform where individual cooperatives and business units operate within distinct tenant organizations (`Organization`). Previously, organization scoping was applied inconsistently across different controllers and services—some used ad-hoc where-clauses, some relied on legacy traits, and others lacked tenant scoping entirely (enabling cross-tenant data leaks and unauthorized mutations in reports, reward redemptions, POS transactions, and administrative interfaces).

A unified, robust, and mathematically sound organization isolation foundation was required without resorting to fragile global Eloquent scopes (`static::addGlobalScope`), which can be accidentally bypassed, cause hidden query regressions, or create unexpected side effects across background queues, seeders, and system administration workflows.

### Decision

1. **Security Invariant:**
   All multi-tenant operations must satisfy the composite security invariant:
   `authenticated identity + functional permission + organization visibility + object / parent ownership = authorized operation`.

2. **Single Canonical Authority (`OrganizationScopeService`):**
   - The canonical organization isolation boundary centers exclusively around `App\Services\Authorization\OrganizationScopeService` and its domain facade `OrganizationScopedQueryService`.
   - Ad-hoc, parallel tenant-scoping frameworks (such as standalone `TenantService` or `TenantResolver` classes) are prohibited.
   - Global Eloquent scopes (`static::addGlobalScope`) are strictly avoided.
   - To prevent cross-domain permission confusion, `OrganizationScopedQueryService::scopeVisibleTo()` and `resolveVisible()` delegate directly to `OrganizationScopeService` without forcing cooperative global permissions on non-cooperative models (e.g. `view_cooperative_all` never satisfies an `Employee` boundary).

3. **Canonical Primitives:**
   - **Query Scoping (`scopeVisibleTo`):** Filters queries to records belonging to the authenticated actor's organization or grants global visibility if the actor possesses the explicit domain global permission.
   - **Safe Visible Object Resolution (`resolveVisible`):** Formally introduced `resolveVisible(Builder|string $queryOrClass, User $user, string|int $id, ?string $globalPermission = null): Model`. Scopes the query first, then resolves the record or throws `ModelNotFoundException` (404 Not Found), preventing cross-tenant resource enumeration.
   - **Existing Object Assertion (`assertVisible`):** Validates that an already-loaded model belongs to the actor's visible organization or throws `AuthorizationException` (403 Forbidden).
   - **Organization Identifier Validation (`assertOrganizationIdentifier`):** Verifies that a target organization ID exists in the database and is non-empty before operations.
   - **POS Daily Closing Target (SEC-P1-06 R1):** `PosDailyClosingService::resolveClosingOrganization()` is the shared HTTP/domain target policy using `visibilityFor(user, 'view_cooperative_all')`. Unit actors use the authoritative visible organization and cannot override it. Global actors must explicitly select a valid organization for both closing queries and mutations; session and home organization are never implicit targets. Missing/invalid global targets raise `ValidationException` (422 for JSON); foreign unit targets raise `AuthorizationException` (403).

4. **Explicit Rules Enforced:**
   - **Rule A (Tenant Isolation):** Standard tenant users are restricted strictly to resources matching their assigned `organization_id`.
   - **Rule B (Explicit Global Authority):** Cross-organization access requires an explicit domain-level global permission (e.g. `view_cooperative_all`, `view_employee_all`). Global access is NEVER granted based on administrative role names (e.g. `Admin Koperasi`), `is_admin` flags, null organization, or wildcard tokens.
   - **Rule C (Null Organization Fails Closed):** If an authenticated actor has `organization_id = null` and lacks an explicit domain global permission, all scoping and assertion primitives fail closed by throwing `AuthorizationException`. Unfiltered queries are never returned.
   - **Rule D (Direct Ownership):** Models with direct tenant ownership resolve via terminal `'organization_id'`.
   - **Rule E (Relational Ownership):** Models whose ownership derives through associations (e.g. `RewardRedemption -> member.organization_id`) resolve via verified Eloquent relationship chains and `whereHas` constraints.
   - **Rule F (Parent / Child Security):** Hierarchical endpoints must resolve the authorized parent object first via `resolveVisible`, then resolve the child through the parent relationship (`$parent->children()->findOrFail($childId)`), preventing cross-parent ID substitution attacks.
   - **Rule G (Client Must Not Assign Tenant Ownership):** Normal tenant requests cannot assign or mutate tenant ownership. Creation/update FormRequests prohibit client-supplied `organization_id` (`'organization_id' => ['prohibited']`) or force ownership to the authenticated context.
   - **Rule H (Aggregates Are Tenant Data):** Analytical queries, counts, sums, and exports must be scoped by organization before calculation.

5. **Fail-Closed Contract & Registry Integrity:**
   - The central registry explicitly defines ownership paths for exactly 38 models (`OrganizationScopeService::registeredPaths()`), with 30 registered global permissions (`registeredGlobalPermissions()`).
   - Representative models implement `App\Contracts\OrganizationScopedModel` declaring their canonical ownership path (`Employee`, `CooperativeMember`, `RewardRedemption`).
   - Global permissions remain strictly defined in the centralized `OrganizationScopeService::GLOBAL_PERMISSIONS` registry.
   - Models not yet contracted or registered (e.g., POS transactions, products, categories, daily closings, payments, transaction items) are documented as known domain gaps to be remediated in later P1 tasks; they fail closed (`OrganizationScopeException`) until explicitly registered.
   - Unregistered models, broken relationship methods, missing database columns, and null-resolved organization IDs throw `OrganizationScopeException` even for administrative actors.

### Consequences

- **P1 Domain Remediation Readiness:** Provides the verified canonical primitives needed to systematically resolve known P1 domain issues (Reward Redemptions, POS Transactions, Cooperative Reports, POS Credit, POS Daily Closing, Points Admin, POS Catalogs) without architectural ambiguity.
- **Zero Regressions:** Fully verified and backwards-compatible with SEC-P0-01 (Webhook Fail-Closed), SEC-P0-02 (Strict Token Abilities), and SEC-P0-03 (Sensitive File Storage).
- **Test Coverage:** Backed by 20 dedicated security foundation tests in `OrganizationIsolationFoundationTest` covering direct ownership, relational ownership, global permissions, cross-domain isolation, unit-only administrative restrictions, null-org fail-closed, unsupported model fail-closed, safe resolution, parent-child isolation, mutation denial with state preservation, forgery prevention, and full registry schema integrity.

---

## ADR-037: Reward Redemption Cross-Organization Isolation (SEC-P1-02)

### Context

Administrative and staff reward redemption workflows previously relied on implicit route model binding to hydrate `RewardRedemption` models without organization scoping, followed by policy authorization. While `RewardRedemptionPolicy` checked `sameOrganization()`, this created an object existence enumeration vulnerability (returning 403 Forbidden for existing foreign UUIDs versus 404 Not Found for non-existent UUIDs) and hydrated foreign models into application memory before tenant isolation checks were performed. Furthermore, any failure to verify organization ownership prior to calling `PointService::updateRedemptionStatus()` risked executing transactional side effects (point refunds, stock restoration, and notification dispatches) across tenant boundaries.

### Decision

1. **Explicit Organization-Scoped Resolution via `resolveVisible`:**
   - Replaced implicit route model binding in `RewardRedemptionController::show` and `updateStatus` with canonical `resolveVisible(RewardRedemption::class, $request->user(), $redemption)`.
   - Query is scoped to the actor's authorized organizations using relational path `member.organization_id` prior to executing `findOrFail($id)`.
   - Foreign organization UUIDs and non-existent UUIDs return an identical 404 Not Found response, completely eliminating cross-tenant existence enumeration.

2. **Strict Mutation Execution Ordering:**
   - Enforced sequence in `RewardRedemptionController::updateStatus`:
     1. Authentication & Route middleware (`can:manage_cooperative_redemption`)
     2. Tenant-scoped resolution (`resolveVisible`)
     3. Functional authorization (`$this->authorize('update', $redemptionModel)`)
     4. FormRequest status validation (`UpdateRedemptionStatusRequest`)
     5. Domain mutation (`PointService::updateRedemptionStatus`)
   - Guaranteed that cross-organization mutation attempts are blocked before `PointService` is reached, preventing unintended point refunds, point balance alterations, reward stock restorations, or notification dispatches.

3. **Client Ownership Forgery Prevention (Rule G):**
   - Added `'organization_id' => ['prohibited']` to `UpdateRedemptionStatusRequest` and `UpdateRewardRequest`.
   - In `StoreRewardRequest`, restricted client-supplied `'organization_id'` strictly to users holding explicit global cooperative authority (`view_cooperative_all`); prohibited for all unit-scoped actors.

4. **Reward Ownership Formalization & Admin Catalog Hardening (R1 & R2):**
   - Formalized `Reward` canonical ownership via `organization_id` by implementing `OrganizationScopedModel` declaring `organizationScopePath(): string { return 'organization_id'; }`.
   - Mapped `Reward::class => 'view_cooperative_all'` exclusively in `OrganizationScopeService::GLOBAL_PERMISSIONS` (the sole canonical registry; no model-level magic permission methods permitted) and registered `RewardPolicy` enforcing `manage_cooperative_rewards` and `sameOrganization()`.
   - Hardened `RewardController` (`index`, `store`, `update`, `destroy`) with `scopeVisibleTo()` on listing and `resolveVisible()` on update/delete using raw string route parameters, preventing unscoped hydration and cross-tenant mutation.
   - Guaranteed that global administrative store workflows never create orphan rewards (`organization_id = null`), enforcing explicit target organization selection for global actors without an organization.

5. **Member Self-Service Catalog & Target Scoping (R1 & R2):**
   - Closed cross-tenant reward selection vulnerability: both `GET /api/v1/rewards` and `GET /member/rewards` strictly filter rewards by `where('organization_id', $member->organization_id)`.
   - In `RewardApiController::redeem` and `MemberPortalController::redeemReward`, replaced route-model binding with raw string identifiers and explicit query scoping (`where('organization_id', $member->organization_id)->findOrFail($reward)`), returning 404 Not Found on foreign rewards.
   - Enforced strict fail-closed member check: members with `organization_id = null` or blank are rejected (403 Forbidden) prior to catalog queries or point sync.

6. **Domain Service Fail-Closed Invariant & Ordering (R1 & R2):**
   - Enforced canonical redemption invariant:
     - `member.organization_id` must be non-null and non-empty.
     - `reward.organization_id` must be non-null and non-empty.
     - `(string) reward.organization_id === (string) member.organization_id`. `null == null` strictly fails closed.
   - Strictly ordered execution in `PointService::redeem()`:
     1. Validate member and reward organization identifiers (cheap pre-sync check).
     2. Call `syncPosPoints($member)` only after tenant equality is proved.
     3. Begin DB transaction and lock `Reward` with `lockForUpdate()`.
     4. Authoritatively re-verify tenant equality on locked instance.
     5. Check balance, reward validity, and stock.
     6. Execute mutations and dispatch notifications.
   - Guaranteed zero side effects on unsynced POS points or notification outbox when unauthorized or cross-tenant redemptions are attempted.

### Consequences

- **Anti-Enumeration Enforced:** Unauthorized cross-tenant detail, update, and redeem requests return 404 Not Found without leaking record existence.
- **Tenant Integrity Guaranteed:** Reward redemptions can never connect members and rewards from different organizations. `null == null` matching is completely prohibited.
- **Side-Effect Safety Verified:** Denied cross-org cancellation, redemption attempts, and unsynced POS sync attempts leave POS points, point transactions, reward stock, member balances, and notification tables strictly untouched.
- **Global Visibility Separation:** Confirmed that `view_cooperative_all` grants read/update access only when paired with valid functional permission (`manage_cooperative_redemption` or `manage_cooperative_rewards`); global actors without functional permissions are denied (403 Forbidden).
- **Centralized Permission Registry Protected:** Regression tests prove that model-level methods like `organizationScopeGlobalPermission()` cannot alter global authorization; authority resides exclusively in `OrganizationScopeService::GLOBAL_PERMISSIONS`.
- **Test Coverage:** Backed by 35 comprehensive feature tests (232 assertions) in `tests/Feature/Security/RewardRedemptionOrganizationIsolationTest.php`.

## ADR-038: POS Transaction and Void Organization Isolation (SEC-P1-03)

### Context

POS transaction creation, transaction history/detail, receipts, void requests, void approvals/rejections, and transaction-parent return entry points previously operated with implicit route model binding or unscoped queries across tenant boundaries. Transactions lacked an explicit `organization_id` column, and client reference uniqueness (`client_reference`) was globally enforced rather than scoped per tenant organization. Furthermore, cross-tenant transactions and void workflows exposed object existence enumeration risks (returning 403 Forbidden on foreign IDs instead of 404 Not Found), allowed cross-organization cart mixtures, permitted foreign member credit or transactions, and risked executing stock adjustments or ledger side effects across tenant boundaries.

### Decision

1. **Database Schema & Composite Tenant Idempotency:**
   - Added `organization_id` (UUID nullable, foreign key to `organizations.id` with `nullOnDelete()`, composite index on `['organization_id', 'sold_at']`) to `pos_transactions`.
   - Relaxed global uniqueness constraint on `client_reference` to composite unique `['organization_id', 'client_reference']`, allowing multiple cooperative units to use identical client reference counters or offline numbering schemes without collisions.
   - Deterministic backfill: safely resolved legacy transactions by requiring unanimous non-null `organization_id` across all cart items and agreement with member organization when present; unresolved/ambiguous records remain `NULL` (fail closed).

2. **Model Contracts & Centralized Permission Registry:**
   - Implemented `OrganizationScopedModel` on `PosTransaction` with direct column path `organizationScopePath(): string { return 'organization_id'; }`.
   - Implemented `OrganizationScopedModel` on `PosVoidRequest` with relational path `organizationScopePath(): string { return 'transaction.organization_id'; }`.
   - Registered canonical global permissions exclusively in `OrganizationScopeService::GLOBAL_PERMISSIONS`:
     - `PosTransaction::class => 'view_cooperative_all'`
     - `PosVoidRequest::class => 'view_cooperative_all'`
   - Preserved centralized registry truth: `registeredPaths(): 38`, `registeredGlobalPermissions(): 33`.

3. **Strict Validation & Tenant Target Resolution (`PosTransactionService`):**
   - Added `'organization_id' => ['prohibited']` and validated `'pos_cashier_shift_id'` in `StorePosTransactionRequest`, preventing client tenant forgery.
   - Enforced strict fail-closed checks in `PosTransactionService::create()`:
     - Cashier must be authenticated and assigned to an organization (or hold explicit `view_cooperative_all` global authority).
     - Target organization resolved authoritatively from cart items: all items must have non-null, matching `pos_products.organization_id`. Mixed carts are rejected (422 Unprocessable Content).
     - Cashier unit organization must match product organization.
     - Cooperative member organization must match target organization (or rejected with 422).
     - Cashier shift must belong to a cashier within the target organization.
     - Transactions stamped authoritatively with resolved `organization_id`.
     - Idempotency checks on `client_reference` strictly scoped to `where('organization_id', $targetOrgId)`.

4. **Offline Sync Hardening (`PosSyncService`):**
   - Scoped `dispatchTransaction` existing transaction lookups by `client_reference` to the authenticated user's `organization_id`, eliminating cross-tenant transaction data leakage on duplicate client references.

5. **Anti-Enumeration via `resolveVisible` on Detail, Receipts, Voids, and Returns:**
   - Replaced route model binding in `PosTransactionHistoryController::show`, `PosTransactionReceiptController::show` and `pdf`, `PosVoidController::store` and `process`, and `PosReturnController::create` and `store` with raw string route parameters and canonical `resolveVisible()`.
   - Scoped listings with `scopeVisibleTo()` in `PosTransactionHistoryController::index` and `PosVoidController::index`.
   - Scoped filter dropdowns in transaction history (`cashiers` and `members`) strictly to entities with transactions within the actor's authorized organization.
   - Cross-tenant requests return 404 Not Found (via `ModelNotFoundException`), completely eliminating object existence enumeration.

6. **Defense-in-Depth in Service Layer:**
   - `PosTransactionService::requestVoid()` enforces `assertVisible($requester, $transaction)`.
   - `PosTransactionService::approveVoid()` and `rejectVoid()` enforce `assertVisible($supervisor, $request)` and `assertVisible($supervisor, $transaction)`.
   - `PosReturnService::create()` enforces `assertVisible($cashier, $transaction)` inside and outside transaction locks.

### Consequences

- **Tenant Isolation Enforced:** Cross-organization transactions, void requests, void approvals/rejections, and returns are strictly blocked.
- **Anti-Enumeration Guaranteed:** Detail, receipt, void, and return endpoints return 404 Not Found for foreign tenant IDs, identical to non-existent records.
- **Multi-Tenant Idempotency:** Distinct organizations can safely use overlapping client references without collision or leakage.
- **Side-Effect Safety Verified:** Failed or unauthorized transactions leave product stock, member credit balances, and accounting ledgers completely untouched.
- **Test Coverage:** Verified by 45 dedicated feature tests (180 assertions) in `tests/Feature/Security/PosTransactionVoidOrganizationIsolationTest.php` and full backward regression pass across all POS suites.

### R1 Addendum (Blockers Resolution & CI Hardening):

1. **Offline Sync Idempotency (Blocker A):**
   - Removed divergent early `PosTransaction` lookup in `PosSyncService::dispatchTransaction()` that inspected `$user->organization_id`.
   - Delegated execution directly to `PosTransactionService::create()`, which authoritatively resolves `targetOrgId` from cart items and enforces tenant-scoped idempotency (`where('organization_id', $targetOrgId)->where('client_reference', $ref)`). This guarantees global operators submitting transactions for foreign organizations receive the correct tenant-scoped transaction rather than leaking or colliding with their home organization.

2. **Inner Lock & Anti-TOCTOU Member Verification (Blocker B):**
   - Re-fetched and locked `CooperativeMember` with `lockForUpdate()->find($memberId)` inside the `PosTransactionService::create()` database transaction.
   - Asserted `!empty($member->organization_id)` and `(string)$member->organization_id === (string)$targetOrgId` immediately after locking, preventing race conditions (TOCTOU) where a member's organization changes concurrently before ledger, credit, or point mutations occur.

3. **Fail-Closed Unauthenticated Cashier in Return Service (Blocker C):**
   - In `PosReturnService::create()`, explicitly throw `AuthorizationException` when `$cashier === null`, ensuring unauthenticated return attempts fail closed before any economic mutations.

4. **Migration Down Guard Against Duplicate References (Blocker D):**
   - In `2026_09_05_000001_add_organization_id_to_pos_transactions_table.php` `down()`, added a pre-flight query checking for cross-organization duplicate non-null `client_reference` values (`HAVING COUNT(*) > 1`).
   - If duplicates exist across tenants, throws `\LogicException` before executing any DDL, preventing migration rollback from corrupting or breaking under global unique constraint violations.

5. **Shift Tenant Validation Matrix (Blocker E):**
   - In `PosTransactionService::create()`, enforced a 4-case fail-closed validation on `'pos_cashier_shift_id'`: requires that the shift exists, the shift has an assigned cashier, the cashier has a non-null `organization_id`, and `shift.cashier.organization_id === targetOrgId`. Throws `ValidationException` (422) for missing, orphan, null-org, or foreign shifts.

6. **Void Product Tenant Integrity (Blocker F):**
   - In `PosTransactionService::approveVoid()`, locked products are verified to belong to `transaction.organization_id` before stock restoration or financial mutations (`!empty($product->organization_id) && (string)$product->organization_id === (string)$transaction->organization_id`). Throws `ValidationException` if corrupted or mismatched.

7. **CI Regression Repairs in Legacy Tests:**
   - Repaired `PosPhase0PolishingTest` fixtures to provide valid same-org tenant setups (`User` and `PosProduct` with matching `organization_id`), allowing intended business validation tests (discount exceeding subtotal, cash received covering total, stock limits, discontinued products) to run without tripping tenant precondition checks.
   - Repaired `PosSprint3ClosingLockTest` supervisor helper to inherit the cashier's organization (`$supervisor = $this->supervisor($cashier)`), reaching the closing lock validation guard.

8. **Expanded Test Suite:**
   - Expanded `PosTransactionVoidOrganizationIsolationTest.php` to 52 tests (208 assertions), adding regression tests for all 6 blockers (A through F).

---

## 🎯 ADR-039: Points Admin Organization Isolation and Explicit Tenant Targeting (SEC-P1-07)

**Status:** ✅ Accepted
**Date:** September 7, 2026
**Deciders:** Security & Core Engineering Teams

### Context

Cooperative points, point adjustments, point history, and reward redemption workflows previously lacked consistent organization isolation across administrative surfaces. Global administrative actors performing mutations on tenant-owned resources (Rewards and Reward Redemptions) could implicitly fall back to the actor's home organization (`user.organization_id`), session context (`active_organization_id`), or object identity alone. This created operational ambiguity and cross-tenant mutation risks when a global actor administered rewards or redemptions across multiple cooperative units. Furthermore, unit-scoped actors attempting to target foreign organizations required consistent fail-closed handling (403 Forbidden) rather than implicit assignment or validation bypass.

### Decision

1. **Explicit Global Tenant Targeting for Reward & Redemption Mutations:**
   - Global actors (holding `view_cooperative_all`) must explicitly provide `organization_id` on all tenant-owned Reward and RewardRedemption mutations:
     - `POST /cooperative/rewards` (`StoreRewardRequest`)
     - `PUT /cooperative/rewards/{reward}` (`UpdateRewardRequest`)
     - `DELETE /cooperative/rewards/{reward}` (`RewardController::destroy`)
     - `PUT /cooperative/redemptions/{redemption}/status` (`UpdateRedemptionStatusRequest`, `RewardRedemptionController::updateStatus`, and `PointService::updateRedemptionStatus`)
   - Eliminated all implicit fallback to `user.organization_id`, session `active_organization_id`, or object identity alone.
   - Global requests missing `organization_id` or providing invalid/non-existent UUIDs fail closed with validation errors (422 Unprocessable Content).
   - Global requests where explicit `organization_id` differs from the target resource's authoritative tenant fail closed with `AuthorizationException` (403 Forbidden).

2. **Authoritative Unit Actor Scoping:**
   - For unit-scoped actors, the target tenant is authoritatively bound to the actor's visible organization (`OrganizationScopeService::resolveTargetOrganization`).
   - Unit actors may omit `organization_id` or supply an `organization_id` matching their own organization.
   - If a unit actor explicitly supplies a foreign `organization_id`, the request immediately fails closed with `AuthorizationException` (403 Forbidden).

3. **Domain Service Defense-in-Depth (`PointService::updateRedemptionStatus`):**
   - Added `?string $targetOrgId = null` and `?User $actor = null` parameters to `PointService::updateRedemptionStatus`.
   - Within the database transaction and under pessimistic row lock (`lockForUpdate()`), authoritatively resolves the target organization and asserts `(string)$redemption->member->organization_id === (string)$resolvedTargetOrgId`. Mismatches throw `AuthorizationException`, preventing direct service invocation bypasses.

4. **Canonical Tenant Query Helper (`OrganizationScopedQueryService`):**
   - Formalized `organizationIdForModel(Model $model): ?string` to extract authoritative tenant IDs from direct or relational ownership paths without duplicating reflection or relationship logic.
   - Added `resolveTargetOrganization(User $user, ?string $targetOrgId = null): string` to centralize actor scoping and permission checks across controllers and services.

5. **Anti-Enumeration and Side-Effect Safety:**
   - Unauthorized or foreign read/update attempts resolve via `resolveVisible()`, returning 404 Not Found to prevent resource existence enumeration.
   - Denied cross-tenant mutation attempts leave database records, point transactions, member balances, reward stock, and transactional notification outbox completely untouched.

### Consequences

- Eliminates multi-tenant ambiguity for global actors: all Reward and Redemption writes require conscious, explicit tenant declaration.
- Unit actors remain strictly confined to their own organization.
- Backward compatibility preserved with existing zero-skip CI suites and legacy ERP test discoveries.
- Test coverage: Backed by 36 tests in `PointsAdminOrganizationIsolationTest`, 35 tests in `RewardRedemptionOrganizationIsolationTest`, and full regression across `P5PointsRewardsTest`.

---

## 🎯 ADR-040: PHPUnit 4-Way Sharding & CI Runtime Optimization (CI-PERF-01)

**Status:** ✅ Accepted
**Date:** September 7, 2026
**Deciders:** Core Engineering Team

### Context

The canonical `PHPUnit Parallel` CI workflow had grown to 253 test files (2,211 tests: 2,092 Feature + 119 Unit) with zero skips and a strict `>= 60%` line coverage gate. On GitHub Actions single-runner execution, this workflow consumed ~63 minutes of wall-clock time, creating severe CI throughput bottlenecks.

Audits of the CI pipeline revealed several optimization opportunities:
1. **Redundant Services:** A `selenium/standalone-chrome` container service was initialized despite zero Dusk or Selenium WebDriver tests in the PHPUnit suite.
2. **Duplicate Test Execution:** `Legacy ERP Recovery Wave 1` tests (4 test files) were explicitly re-executed after the full parallel suite had already executed them.
3. **Repeated Frontend Builds:** Each PHPUnit runner spent minutes running `npm ci`, `wayfinder:generate`, and `npm run build` merely to provide `public/build/manifest.json` for Inertia view tests.
4. **Monolithic Suite:** All 253 canonical test files were executed sequentially on a single runner instead of leveraging parallel GitHub Actions runners.

### Decision

1. **Deterministic 4-Way Test Sharding (`bin/ci/phpunit-shard`):**
   - Partition the canonical 253 SQLite test files across 4 runners using deterministic Greedy Longest Processing Time (LPT) balancing.
   - Weight heuristic: `weight = lineCount + (testMethodCount * 25)`.
   - Results in balanced shards: Shard 1 (63 files, 519 tests, 29,137 weight), Shard 2 (63 files, 531 tests, 29,137 weight), Shard 3 (63 files, 542 tests, 29,142 weight), Shard 4 (64 files, 543 tests, 29,143 weight).
   - Enforce Mutually Exclusive & Collectively Exhaustive (MECE) validation before execution (`php bin/ci/phpunit-shard verify --total=4`).
   - Generate dynamic per-shard `phpunit.shard.xml` with dedicated `<coverage>` and `<logging>` outputs.

2. **Frontend Asset Sharing & Service Cleanup:**
   - Eliminate the unused `selenium` service container from CI runners.
   - Eliminate redundant post-suite execution of `Legacy ERP Recovery Wave 1` tests.
   - Upload compiled `public/build` assets from the `frontend-build` job and download them into shard runners, eliminating redundant Node.js dependency installs and Vite builds across the 4 shard runners.

3. **Fail-Closed Aggregation & Branch Protection Gate (`bin/ci/phpunit-aggregate`):**
   - Preserve the exact required check name `PHPUnit Parallel` for branch-protection compatibility.
   - Aggregate results from all 4 shards: download JUnit XML and `.cov` raw coverage artifacts.
   - Enforce fail-closed quality gates:
     - 4/4 JUnit XML files and 4/4 `.cov` files present and readable.
     - Total tests executed `>= 2211`.
     - Zero test failures, zero test errors, and zero skipped tests (`failOnSkipped="true"` preserved).
     - Merge coverage via `SebastianBergmann\CodeCoverage\CodeCoverage::merge()`.
     - Combined line coverage `>= 60.0%`.

### Consequences

- **Wall-Clock Reduction:** Shards run concurrently on 4 GitHub Actions runners, reducing execution time toward the target of `<= 25 minutes`.
- **Zero Production Risk:** Zero modifications to `app/` application source code.
- **Coverage & Quality Preservation:** Zero skips enforced; combined code coverage gate enforced at `>= 60.0%`.
- **Deterministic CI:** Sharding is purely deterministic and reproducible locally via CLI commands.
- **Seamless Branch Protection:** Required status check `PHPUnit Parallel` remains intact and acts as the authoritative gatekeeper.

---

### CI-PERF-02 execution addendum — 2026-10-04

Keep the existing full validation contract while separating parallel Phase 4
execution from its final fail-closed mandatory readiness decision. Deterministic
LPT now supports source-controlled runtime weights with content-hash binding,
new/changed-file static fallback, controlled successful JUnit collection,
and deterministic heavy-first file order in the existing ParaTest worker queue.
Bootstrap estimates are labelled; measured full CI determines acceptance.
Final iteration uses six shards from one validated matrix/count output shared
by partition checks, configuration and coverage aggregation.
Public frontend artifacts are source/digest bound. Playwright retains its
distinct environment-specific build after the pilot rejected input equivalence. Whole-repository Pint uses its
existing parallel option. CI/control changes never repromote or redeploy the
QA application candidate. Baseline, trust boundaries and measured results are
recorded in `docs/ci-performance.md`; all original threshold/security/database/
UI/a11y contracts remain mandatory. This supersedes ADR-040's static-only
execution strategy, not its coverage or regression guarantees.

---

## 🎯 ADR-041: Savings Payment Ledger Correction, Cancellation, and Reconstructable Audit Trail

**Status:** ✅ Accepted
**Date:** September 23, 2026
**Deciders:** Core Engineering Team

### Context

Cooperative member dues and savings payments (`CooperativePayment`) generate financial entries in `cooperative_ledger_entries` (under `ledger_scope = 'SAVINGS'`), issue member receipts (`CooperativeReceipt`), and update dues invoices (`CooperativeDuesInvoice`). In operational environments, data-entry errors occur (such as incorrect amounts entered by cashiers, wrong payment methods, wrong payment dates, or duplicate records).

Two competing accounting models exist for handling corrections in subledger systems:
1. **Compensating Reversal Model:** Post explicit contra-entries (debit reversal for payments) to negate erroneous records, leaving erroneous records intact.
2. **Authorized In-Place Revision & Destructive Subledger Cancellation with Full Audit Trail:** Allow strictly authorized central administrators (`System Admin` with `manage_cooperative_ledger` permission) to either revise transaction attributes in-place or cancel payments destructively from the operational subledger while recording immutable, reconstructable audit logs (`audit_logs`) and approval transitions (`approval_logs`), while synchronously restoring invoice balances and revoking issued receipts.

Contract rows FIN-002 and FIN-003 previously referenced an informal "established product design" without formal architectural documentation, creating ambiguity during audits.

### Decision

1. **Authorization Hard Boundary:**
   - Operational ledger corrections (`POST /cooperative/ledger/{entry}/cancel-payment` and `POST /cooperative/ledger/{entry}/revise-payment`) are strictly restricted to `System Admin` possessing `manage_cooperative_ledger` permission.
   - Cooperative staff roles (`Pengurus Koperasi`, `Admin Koperasi`, `Manajer Koperasi`, `Kasir Koperasi`, `Admin Pusat`) are strictly forbidden (`403 Forbidden`) from modifying or cancelling posted payment ledger entries.

2. **Payment Cancellation Semantics (FIN-002):**
   - The associated `CooperativeLedgerEntry` record is destructively deleted from the active operational ledger to ensure member account balances, summaries, and category totals immediately reflect true corrected positions without requiring artificial contra-transaction clutter in member-facing views.
   - The parent `CooperativePayment` is transitioned to `status = 'VOID'`. Persisted payment `amount` remains preserved, while economic validity is nullified by `status = 'VOID'`.
   - The associated `CooperativeReceipt` is deleted, and receipt metadata on the payment is cleared.
   - The associated `CooperativeDuesInvoice` has its `paid_amount` decremented by the cancelled payment amount; if paid amount drops below invoice amount, invoice status reverts from `PAID` to `UNPAID` (or `PARTIAL`).
   - Guard against period locks (`CooperativePeriodLock`): payments in locked periods cannot be cancelled.
   - Guard against bank reconciliation: payments already reconciled with bank statements cannot be cancelled.

3. **In-Place Payment Revision Semantics (FIN-003):**
   - For corrections of amount, payment method, date, or notes, the `CooperativePayment` and its associated `CooperativeLedgerEntry` are updated in-place.
   - The delta difference (`new_amount - old_amount`) is synchronously applied to `CooperativeDuesInvoice.paid_amount`.
   - For mandatory fixed-amount contribution types (`POKOK`, `WAJIB`), the revised amount must match the configured default amount.
   - The previous receipt is revoked and reissued to reflect the corrected transaction date and amount.
   - Guard against period locks across both the original and revised transaction dates.

4. **Reconstructable Audit Trail:**
   - Every cancellation and revision writes an `ApprovalLog` documenting the status transition and reason.
   - Every cancellation and revision writes a structured `AuditLog` capturing:
     - Actor identity (`user_id`, roles) and execution timestamp (`occurred_at`).
     - Payment identity (`payment_id`), member identity (`member_id`), and invoice identity (`invoice_id`).
     - Complete `old_values` snapshot: `status`, `amount` (persisted amount), `effective_ledger_amount`, `paid_at`, `payment_method`, `notes`.
     - Complete `new_values` snapshot: `status`, `amount` (persisted amount), `effective_ledger_amount`, `paid_at`, `payment_method`, `notes`.
     - Mandatory non-empty business justification `reason`.
   - Payment snapshot fields (`old_values`, `new_values`) represent actual persisted `CooperativePayment` state (`amount` matches database record, not artificial zero).
   - Transaction status (`status = 'VOID'`) controls economic validity and nullifies the transaction.
   - The deleted active ledger entry effect (`effective_ledger_amount = 0.0`) is distinct from the persisted payment amount.
   - Audit log and approval history preserve the full correction evidence and non-repudiation.

### Consequences

- **Audit Compliance:** Eliminates ambiguity by formally establishing the authorized in-place/cancellation model with complete audit trail reconstructability.
- **Operational Clarity:** Prevents member confusion from reversal contra-entries on basic dues receipts while guaranteeing zero unrecorded data mutations.
- **Security:** Strict `System Admin` authorization with `manage_cooperative_ledger` permission prevents unauthorized staff tampering.

## ADR-039: Safe Fresh Installation and Migration Target Guard

**Status:** Accepted
**Date:** September 25, 2026

### Decision

- Composer dependency/setup workflows must not run database migrations implicitly. Database provisioning and forward migration are explicit operator steps.
- Migration commands require an explicit, non-template environment and database target. QA/staging migrations require PostgreSQL, a QA/test/staging-named database, and the explicit `--force` option. Production follows the existing deployment contract and requires its explicit `--force` migration flow.
- The `.env.example` values are an unconfigured QA template, not production credentials or an approved database target. Operators must replace/verify the target before migration.
- `public/storage` is runtime state and is not tracked in Git; Laravel creates the platform-appropriate link to `storage/app/public`. Private document and payment-proof storage remains separate.
- Privileged admin passwords are entered through hidden prompts or standard input. Password command-line options are restricted to automated tests.

### Consequences

- Fresh dependency installation cannot silently mutate an arbitrary database.
- QA remains an operator-provisioned, disposable PostgreSQL target; the guard is not a substitute for verifying database ownership or emptiness.
- Windows checkouts no longer depend on Git symlink materialization for the public storage link.

## ADR-042: FCM HTTP v1 and Server Credential Boundary

**Status:** Accepted for implementation; production activation pending RC-11.
**Date:** September 28, 2026.

The release owner requires Android push for Bundle A. Legacy FCM server-key
delivery is replaced by HTTP v1 using a private mounted service-account JSON
and explicit target project. Existing JWT/OpenSSL/HTTP facilities are reused;
no dependency is added. OAuth assertions have a fixed Google audience and FCM
scope, fixed HTTPS destinations, and no redirects. Access tokens are cached
only within the provider instance until a conservative expiry and invalidated
on credential change or HTTP 401; no shared cache stores bearer credentials.

Preflight validates credential shape/readability/RSA key and rejects legacy
server keys without making network calls. `--require-android-push` prevents a
disabled provider from satisfying this release's operator gate. Real IAM,
device receipt, Kotlin behavior, and recovery remain external evidence.

FCM errors expose only safe status information. Only typed `UNREGISTERED`
responses revoke devices. Partial transient failures keep the outbox retryable;
push retries use exponential delay (minimum one minute) and honor Retry-After.
Existing non-push retry semantics remain unchanged. The delivery guarantee is
at-least-once, not exactly-once across multiple devices.

Android companion authorization was subsequently granted for `F:\kojayaapp`.
HTTP v1 messages are data-only with reserved recipient user ID, protocol version,
title/body fields. The receiver checks a current-session-bound registration
identity before showing a notification; FCM notification payloads would bypass
that check in background. Account/logout changes invalidate local delivery and
clear displayed messages. Existing register-device request/response stays intact;
no schema change. This is a coordinated sender/client rollout, not an assertion
that unknown older clients understand the new payload. Actual device acceptance
and environment provisioning remain release gates.

### 2026-12-18 — Member channel preferences and transactional delivery

Member events now use the cooperative outbox for durable deduplication and
delivery. Database inbox and push are independently controlled by the member's
notification preferences. With no saved preferences, the inbox remains enabled
and push remains disabled. Member push targets only member-app registrations
and rechecks opt-out at delivery time.

The webhook delegates notification delivery to the established outbox instead
of emitting an additional push or inbox copy. A failed channel preparation
rolls back both prepared channels before retry. The existing queue and scheduler
remain responsible for retry delivery. Non-member event routing is preserved.
This extends the database-only activation described in ADR-023.

## ADR-DEPLOY-QA-001: Separate Fail-Closed QA Cutover

**Status:** Accepted for implementation in RC-11-FIX-05B

### Context

The historical QA serving checkout cannot provide the rc.7 managed pre-deploy
backup contract, while running the production deployment script from the
isolated candidate does not switch the serving checkout. The production
preflight also enforces production-specific gates.

### Decision

Add a dedicated `bin/deploy-qa.sh` path. It requires an exact approved SHA,
separate clean candidate and serving worktrees, private QA runtime input, a
fresh owner traffic-hold attestation, and stopped/disabled Kojaya-only worker
and scheduler units. It verifies both Laravel and independent PostgreSQL
identity against `kojaya_qa` before backup and again after cutover, then
performs managed backup verification before touching the serving checkout.

Before migration starts, failures restore the previous code and runtime
configuration but retain maintenance and the traffic hold. After migration
starts, the script retains the candidate and database state and requires
operator recovery. QA deploys never start queue workers or scheduler services;
external traffic release remains a separate QA acceptance gate.

### Consequences

The existing production `bin/deploy.sh` remains unchanged. QA deployment needs
an explicit, current traffic-hold attestation and protected runtime file. The
new source change creates a new release-candidate SHA; the prior rc.7 approval
does not authorize a later candidate or any production deployment.

### 2026-12-18 — Member loan schedules begin at disbursement

The member API accepts loan applications without first_due_date, matching the
native Kotlin request. It snapshots the principal, term, interest and fees at
application time. Until disbursement, first_due_date is null and installments
are empty.

For these deferred loans, installment N is due N calendar months after the
recorded disbursement date. A missing day uses the final day of the target
month, preserving the original anchor for later months. Repeated disbursement
does not create a second schedule or ledger entry. Existing schedules and the
staff workflow retain their previously selected dates.

A forward migration makes loans.first_due_date nullable. Rollback refuses to
restore NOT NULL while deferred loans exist. Deployment must apply this
migration before accepting applications that omit the date.

## 2026-10-24 — Native member receipt download

Keep signed, verified-session web downloads unchanged. Add a separate Sanctum
`member:read` binary PDF route with canonical member organization visibility,
payment/receipt ownership and APPROVED status checks. Serve only service-managed
private local receipt paths, with no public fallback or external redirect. Reuse
locked idempotent receipt issuance; downloading does not re-post financial entries.
The Android client must request this fixed authenticated route, not forward its
token to a metadata URL. Source merge does not deploy this endpoint to QA.


## 2026-10-25: local member-session protocol2 candidate

Choose an additive, feature-disabled member-only session family with single-use
renewal rotation and server-side revocation rather than extending legacy PAT life.
Fresh security fingerprint checks cover bulk role/tenant/password changes without
relying only on Eloquent events. Preserve Sanctum's pre-existing validity decision.
Server clock and absolute deadlines are authoritative; Android uses a monotonic
in-process access deadline and renews on restore. Unknown rotation outcome requires
reauthentication; no financial write replay or retry grace that hides credential reuse.
Normal mode is memory-only; remembered mode uses atomic encrypted persistence.
TTL proposals, normal mode policy, cross-app legacy password revocation, retention
and financial step-up remain policy decisions before live activation. This source
candidate does not authorize publishing, migrations, settings or deployments.


### Payment review clarification — 2026-10-27

Pending manual payment cancellation is distinct from correction of posted subledger entries: the same cooperative operator authorized for the payment queue may transition an unposted, unreconciled, non-gateway PENDING submission to VOID, with a required reason and atomic approval/audit history. Proof and submitted amount remain intact; no ledger or receipt is created/removed. Existing System Admin-only correction rules for posted payments remain authoritative.

The owner requires explicit invoice-month selection. Approval may not exceed the locked invoice's remaining balance; duplicate submissions never move automatically to a subsequent month. Mandatory-savings ledger descriptions derive their month/year from the selected invoice, allowing arrears for distinct months to be collected on the same transaction date.
