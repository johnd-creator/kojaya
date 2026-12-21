# KojayaPro & Kojayaku - Development Plan & Roadmap

## Rencana v1.1.0 — Pembayaran iuran beberapa periode di muka

Status: **implementasi v1.1.0; publikasi dan deployment dilacak terpisah**. Baseline aplikasi
tetap v1.0.3. Target tag baru adalah `v1.1.0`; tag tidak dibuat pada commit
perencanaan ini. Rencana ini tidak mengubah perilaku pembayaran yang berjalan.

### Hasil yang dituju

Admin dapat mencatat satu penerimaan tunai/transfer untuk beberapa bulan iuran
anggota. Contoh: Rp600.000 diterima pada 20 Desember untuk Januari–Juni dengan
iuran Rp100.000 per bulan. Sistem menyimpan satu kelompok penerimaan dengan
enam alokasi pembayaran, melunasi invoice Januari–Juni, dan menampilkan Juli
sebagai periode berikutnya yang belum dibayar, jika tidak ada tunggakan lain.
Invoice yang lunas tetap menjadi riwayat; generator bulanan tidak menerbitkan
ulang tagihan belum lunas untuk periode yang sudah dilunasi.

### Ruang lingkup dan aturan yang diusulkan

- Rilis awal mencakup iuran/simpanan wajib bulanan melalui web admin, dengan
  metode tunai atau transfer manual. Angsuran pinjaman, pembayaran otomatis
  gateway, dan perubahan aplikasi Android tidak termasuk implementasi awal.
- Form memilih anggota, jenis iuran bulanan, bulan awal, jumlah bulan, tanggal
  penerimaan sebenarnya, referensi, catatan, dan bukti transfer bila tersedia.
  Batas awal yang diusulkan adalah 1–12 bulan; tetapkan batas final sebelum
  implementasi validasi. Default alokasi melunasi sisa setiap invoice terpilih,
  tanpa menampung kelebihan uang sebagai saldo bebas.
- Periode adalah rentang kalender eksplisit. Januari–Juni tetap enam periode
  tersebut walaupun Januari sudah lunas; jangan diam-diam menggeser ke Juli.
  Preview menandai periode lunas, menghitung sisa invoice parsial, serta total
  uang yang perlu diterima. Rentang tanpa sisa tagihan tidak boleh diproses.
- Nominal harus sama dengan total sisa pada preview. Kelebihan/kekurangan uang
  ditolak dengan pesan jelas pada rilis awal. Tunggakan di luar rentang tetap
  ditampilkan dan tidak dialokasikan otomatis tanpa pilihan operator.
- Gunakan invoice yang sudah ada dan pertahankan nominalnya. Invoice yang belum
  ada disiapkan secara terarah hanya untuk anggota, jenis, dan periode pilihan;
  jangan memanggil generator massal seluruh anggota dari form ini. Terapkan
  kelayakan keanggotaan dan larangan periode terkunci pada setiap periode.
- Bedakan tanggal penerimaan uang dan periode kewajiban. Sebelum perubahan
  posting, dokumentasikan pemetaan keduanya pada ledger, laporan kas, laporan
  simpanan, dan closing berdasarkan pola akuntansi yang ada. Laporan penerimaan
  tidak boleh menghitung kelompok dan alokasinya dua kali atau menggeser
  tanggal uang diterima ke tanggal bulan mendatang.
- Status lunas hanya timbul setelah alokasi disetujui/dibukukan. Gunakan aturan
  kewenangan dan approval manual yang berlaku, tanpa memberikan izin baru
  berdasarkan urutan role saja. Pembayaran lama tetap memakai alur yang ada.
- Perubahan tarif setelah pembayaran tidak boleh mengubah invoice lunas atau
  membuka tagihan tambahan secara diam-diam. Kebijakan selisih tarif membutuhkan
  keputusan bisnis terpisah; bukukan snapshot nominal saat pembayaran.

### Desain implementasi yang akan direview

1. **Pemetaan domain dan kontrak.** Periksa service pembayaran, generator iuran,
   ledger/receipt, period lock, pembatalan, reservasi payment intent, serta
   proses ekspor bank. Konfirmasi aturan nominal, batas bulan, dan pemetaan
   tanggal/periode sebelum mengubah side effect keuangan. Pakai canonical
   organization scoping dan periksa kepemilikan seluruh invoice.
2. **Kelompok dan alokasi pembayaran.** Usulkan satu record kelompok penerimaan
   yang mereferensikan pembayaran per invoice melalui service yang sudah ada.
   Review schema dan tambahkan migrasi forward yang diperlukan, dengan jumlah
   uang presisi dua desimal. Definisikan kelompok sebagai pengelompokan, bukan
   tambahan posting kas. Hindari migrasi ulang data pembayaran lama.
3. **Preview tanpa mutasi.** Tampilkan anggota, daftar bulan, status invoice,
   nominal awal, sisa, periode yang dilewati, tunggakan lain, dan total. Jangan
   membuat invoice atau payment hanya karena operator membuka preview.
4. **Eksekusi atomik.** Validasi ulang snapshot preview, tarif, sisa invoice,
   eligibility, izin, dan period lock di server. Gunakan transaksi, lock invoice
   berurutan, unique constraint yang sesuai, dan idempotency key per organisasi
   beserta hash payload. Retry tidak menggandakan kelompok, alokasi, receipt,
   ledger, atau notifikasi; payload berbeda pada key yang sama harus ditolak.
   Jika satu alokasi gagal, seluruh transaksi dibatalkan. Koordinasikan dengan
   pembayaran manual/gateway lain yang sedang berjalan atau direservasi.
5. **UI dan riwayat.** Tambahkan aksi "Bayar beberapa bulan" di halaman Iuran,
   preview konfirmasi yang jelas, status proses, pesan validasi, serta ringkasan
   "Lunas sampai Juni" yang diturunkan dari cakupan nyata, bukan hanya bulan
   terjauh. Riwayat/receipt kelompok memperlihatkan total dan rincian per bulan.
   Tunggakan atau celah periode tidak boleh tersamarkan oleh ringkasan tersebut.
6. **Generator, tagihan, dan bank.** Generator tetap menggunakan invoice yang
   sama untuk anggota/jenis/periode. Tagihan lunas tidak masuk daftar belum
   lunas atau ekspor penagihan bank berikutnya. File yang telanjur dikirim ke
   bank perlu penanganan operasional eksplisit; perubahan di aplikasi tidak
   dapat membatalkan instruksi bank yang sudah diproses secara otomatis.
7. **Pembatalan dan audit.** Definisikan pembatalan kelompok utuh sebagai alur
   awal: alasan wajib, izin yang sesuai, cek seluruh periode, reversal yang
   mengikuti service existing, dan pembukaan kembali sisa invoice yang benar.
   Tidak menghapus histori. Kegagalan satu reversal membatalkan semua reversal.
   Refund uang fisik/bank dibedakan dari pembatalan pembukuan; tidak dilakukan
   otomatis. Catat actor, referensi, rentang, serta kaitan record untuk audit.

### Pengujian dan kriteria penerimaan

- Contoh enam bulan menghasilkan total Rp600.000, enam alokasi masing-masing
  Rp100.000, invoice lunas, dan satu total penerimaan tanpa posting ganda.
- Generator diulang untuk masing-masing enam bulan: invoice/pembayaran tetap
  sama dan tidak ada tagihan belum lunas baru. Bulan ketujuh dapat ditagih normal.
- Uji rentang lintas tahun, Februari/tahun kabisat, bulan yang sudah lunas,
  invoice parsial, tunggakan di luar rentang, perubahan tarif setelah preview,
  anggota tidak aktif, periode terkunci, nominal salah, dan preview kedaluwarsa.
- Uji izin dan isolasi organisasi, termasuk payload campuran invoice organisasi
  lain. Uji retry, submit serentak, race dengan pembayaran/gateway lain, serta
  rollback jika pembuatan invoice, approval, ledger, atau alokasi gagal.
- Uji receipt, audit, pembatalan/reversal, pelaporan tanggal penerimaan versus
  periode iuran, saldo simpanan, dan pengecualian pada penagihan bank. Notifikasi
  harus konsisten dengan commit transaksi dan tidak terkirim ganda karena retry.
- Jalankan PHPUnit terkait di SQLite memory dan PostgreSQL terisolasi untuk
  concurrency. Jangan menggunakan database lokal bersama atau produksi sebagai
  database pengujian. Jalankan lint/type/build dan pemeriksaan browser pada
  desktop/mobile serta role relevan. Pengujian data keuangan di QA memakai
  fixture yang disetujui, bukan membuat transaksi uji pada anggota produksi.

### Versi, tag, dan catatan rilis

- Target rilis **v1.1.0**, karena menambah fitur kompatibel dengan alur lama.
  Jika review menemukan perubahan kontrak yang tidak kompatibel, tinjau kembali
  penomoran sebelum implementasi; jangan menaikkan versi API secara otomatis.
- Saat fitur siap dirilis, selaraskan `config/app.php`, contoh konfigurasi
  `APP_VERSION`, informasi versi proyek, dan versi login/sidebar. Susun entri
  `CHANGELOG.md` berdasarkan fitur yang benar-benar selesai serta batasannya.
- Setelah PR fitur di-merge dan semua CI wajib hijau, buat annotated tag
  `v1.1.0` pada **commit hasil merge yang berisi implementasi**, push tag, dan
  buat GitHub Release dengan ringkasan alokasi periode, contoh enam bulan,
  petunjuk penggunaan, perubahan schema, serta batasan refund/bank/Android.
- Jangan memindahkan atau menimpa tag lama v1.0.3. Tag v1.1.0 belum dibuat oleh
  pekerjaan perencanaan ini. Verifikasi ulang ketersediaan tag saat rilis.
- Deploy SHA yang sama ke QA terlebih dahulu, verifikasi skenario penerimaan,
  lalu ke produksi sesuai runbook backup/migrasi/traffic hold. Set konfigurasi
  runtime `APP_VERSION=1.1.0`, rebuild cache, dan verifikasi versi yang tampil.
  Bedakan status merge, tag/release, dan deploy dalam laporan penyelesaian.

## 🗺️ Project Roadmap

### **Phase 1: Foundation & Core Modules** ✅ **COMPLETED**
**Timeline:** February - March 2026

**Completed:**
- ✅ Laravel 12 + Vue 3 + Inertia.js setup
- ✅ Authentication & authorization (Sanctum + Spatie Permission)
- ✅ Multi-organization support
- ✅ Employee management module
- ✅ Attendance system (GPS-based)
- ✅ Leave management
- ✅ Payroll calculation (BPJS, PPh21)
- ✅ Basic reporting system

**Deliverables:**
- Working web admin panel (KojayaPro)
- Core HRM functionality
- API infrastructure for mobile

---

### **Phase 2: Advanced Features** ✅ **COMPLETED**
**Timeline:** March - April 2026

**Completed:**
- ✅ Project management (Gantt charts, milestones)
- ✅ Procurement workflow (PR → PO → GRN)
- ✅ Maintenance & asset management
- ✅ Technician work order API
- ✅ Cooperative management module
- ✅ POS system with inventory
- ✅ Advanced reporting (compliance, consolidated)
- ✅ Audit logging system

**Deliverables:**
- Full ERP functionality (10+ modules)
- Technician mobile API (5 endpoints)
- Cooperative API (12+ endpoints)
- POS API (2 endpoints)

---

### **Phase 3: Kojayaku Development** ✅ **COMPLETED**
**Timeline:** May - July 2026 (3 months)

**Completed:**
- ✅ **Kojayaku Web App** (Responsive Web)
  - Vue 3 + Inertia.js (shared with KojayaPro)
  - Member profile & dashboard with onboarding flow
  - Savings balance, history, and withdrawal requests
  - Loan application, tracking, and restructure requests
  - Points & rewards redemption with return/refund
  - Transaction history with digital receipts
  - Mobile-responsive design
  - Status journey for payments, loans, and rewards

- ✅ **Kojayaku API Completion**
  - Savings API endpoints (balance, ledger, statements, withdrawal)
  - Loans API endpoints (apply, track, calculator, restructure)
  - Points & Rewards API (balance, history, redemption)
  - Transactions API (history, detail, returns)
  - Onboarding API (status, step completion)
  - NPL aging report API
  - Member self-service endpoints (SHU, notifications, support tickets)

- ✅ **Technician Mobile API**
  - Work order pagination, filters, and field metadata
  - Evidence attachments, spare part consumption, timeline logs
  - Offline sync tables and idempotent sync
  - GPS-based completion with photo evidence
  - Escalation and supervisor reopen flow

- ✅ **Employee ESS API**
  - Attendance with GPS metadata and correction workflow
  - Leave requests with cancellation
  - Overtime and reimbursement submissions
  - Payslip list and PDF download
  - THR entitlement tracking and endpoint
  - Shift roster, compliance, and notifications

- ✅ **Production Infrastructure**
  - `.env.example` for CI and developer setup
  - API response normalization middleware
  - Standardized API error format with error codes
  - 13 API Resource classes for mobile endpoints
  - Data retention pruning (logs, audit_logs)
  - Database backup automation with scheduling
  - Deployment workflow (`.github/workflows/deploy.yml`)
  - WhatsApp notification foundation

**Deliverables:**
- Kojayaku web app (responsive) ✅
- Kojayaku API (savings, loans, points, transactions, onboarding) ✅
- Technician mobile API (work orders, offline sync, GPS) ✅
- ESS mobile API (attendance, leave, payslip, THR) ✅
- Production infrastructure (backup, retention, deploy) ✅
- Push notification support (FCM + WhatsApp) ✅

---

### **Phase 4: Payment & Notification Integration** ✅ **FOUNDATION COMPLETE**
**Timeline:** August - September 2026 (2 months)

**Completed:**
- ✅ Payment gateway foundation (Midtrans adapter, internal fallback)
  - Payment provider abstraction with `PaymentGatewayInterface`
  - Midtrans webhook verification with idempotency
  - FCM push token registration and delivery
  - Transactional notification outbox with retry processor

**Remaining for Production:**
- ⏳ Payment gateway production credential validation
- ⏳ Live payment processing (credit card, QRIS, VA, e-wallet)
- ⏳ WhatsApp Business API production setup
- ⏳ WhatsApp notification templates approved by Meta

**Completed Notifications:**
- ✅ WhatsApp opt-in/opt-out preferences
- ✅ Unpaid dues reminder via WhatsApp (`notifications:whatsapp-dues-reminders`)
- ✅ Leave approval/rejection WhatsApp notifications
- ✅ FCM push notification foundation

---

### **Phase 5: Advanced Analytics & AI** ⏳ **FUTURE**
**Timeline:** Q4 2026 onwards

**Planned:**
- ⏳ Business Intelligence Dashboard
  - Advanced charts & KPIs
  - Predictive analytics
  - Cash flow forecasting

- ⏳ AI-Powered Features
  - Automated approval recommendations
  - Anomaly detection (fraud)
  - Employee churn prediction
  - Optimal scheduling suggestions

**Deliverables:**
- BI dashboard with real-time data
- ML models for predictions
- Advanced reporting capabilities

---

## 📅 Sprint Plan (Next 3 Months)

### **Sprint 1: Mobile App Foundation (2 weeks)**
**Date:** May 1 - May 14, 2026

**Goals:**
- Setup Android project (Kotlin + Jetpack Compose)
- Implement authentication flow
- Create base UI components
- Setup API client (Retrofit + OkHttp)

**Deliverables:**
- Android project structure
- Login/logout functionality
- API client library
- Base UI components (buttons, inputs, cards)

**Definition of Done:**
- [ ] Android app can login with Sanctum token
- [ ] Base UI component library created
- [ ] API client with error handling
- [ ] Unit tests for API client

---

### **Sprint 2: Technician App MVP (3 weeks)**
**Date:** May 15 - June 4, 2026

**Goals:**
- Work order list screen
- Work order detail screen
- Checklist completion feature
- Start/complete work order actions
- Offline mode foundation

**Deliverables:**
- Work order list with filters (status, priority)
- Work order detail with asset info
- Checklist item toggle
- Status update (start, complete)
- Local database (Room) for offline storage

**Definition of Done:**
- [ ] Technician can view assigned work orders
- [ ] Technician can start/complete work orders
- [ ] Checklist items can be updated
- [ ] Offline mode works (data synced when online)
- [ ] Integration tests for API calls

---

### **Sprint 3: Cooperative App MVP (3 weeks)**
**Date:** June 5 - June 25, 2026

**Goals:**
- Member login & profile
- Dues invoice list
- Payment history
- Member ledger view
- Push notification setup

**Deliverables:**
- Member authentication
- Invoice list with filters
- Payment history
- Real-time ledger balance
- FCM integration for notifications

**Definition of Done:**
- [ ] Members can login and view profile
- [ ] Members can see their dues invoices
- [ ] Members can view payment history
- [ ] Push notifications work
- [ ] E2E tests for critical flows

---

### **Sprint 4: ESS App MVP (3 weeks)**
**Date:** June 26 - July 16, 2026

**Goals:**
- GPS attendance (check-in/out)
- Leave request submission
- Payslip viewer (PDF)
- Certificate & MCU list
- Geofence validation

**Deliverables:**
- Attendance with GPS tracking
- Geofence validation logic
- Leave request form
- PDF viewer for payslips
- Certificate expiry alerts

**Definition of Done:**
- [ ] Employees can check-in/out with GPS
- [ ] Geofence validation works
- [ ] Leave requests can be submitted
- [ ] Payslips can be viewed
- [ ] Certificate expiry reminders work
- [ ] Manual tests completed

---

### **Sprint 5: Payment Gateway Integration (2 weeks)**
**Date:** July 17 - July 30, 2026

**Goals:**
- Midtrans/Xendit integration
- Payment UI in mobile apps
- Webhook handling
- Payment status updates

**Deliverables:**
- Payment gateway configured
- Payment UI in cooperative app
- Webhook endpoint for payment updates
- Automated payment status sync

**Definition of Done:**
- [ ] Members can pay dues online
- [ ] Payment status updates automatically
- [ ] Webhook handles payment callbacks
- [ ] Integration tests pass

---

### **Sprint 6: WhatsApp Notification (2 weeks)**
**Date:** August 1 - August 14, 2026

**Goals:**
- WhatsApp Business API setup
- Notification templates
- Automated reminder system
- Notification dashboard

**Deliverables:**
- WhatsApp API configured
- Message templates approved
- Automated dues reminder
- Leave status notifications
- Notification logging

**Definition of Done:**
- [ ] WhatsApp API working
- [ ] Automatic dues reminders sent
- [ ] Leave approval notifications work
- [ ] Notifications logged
- [ ] User can opt-out

---

## 🎯 Milestones

| Milestone | Target Date | Status |
|-----------|-------------|--------|
| **M1: Core HRM Live** | March 31, 2026 | ✅ Completed |
| **M2: Full ERP Live** | April 30, 2026 | ✅ Completed |
| **M3: Technician API Complete** | June 4, 2026 | ✅ Completed |
| **M4: Cooperative API Complete** | June 25, 2026 | ✅ Completed |
| **M5: ESS API Complete** | July 16, 2026 | ✅ Completed |
| **M6: Production Infrastructure** | July 30, 2026 | ✅ Completed |
| **M7: Payment Gateway Production** | August 14, 2026 | ⏳ Planned |
| **M8: Production Launch** | August 31, 2026 | ⏳ Planned |

---

## 📊 Resource Allocation

### **Current Team (Ideal)**
- Backend Developer (Laravel): 1-2 persons
- Frontend Developer (Vue 3): 1 person
- Mobile Developer (Android): 1-2 persons (Phase 3+)
- UI/UX Designer: 1 person (part-time, contract)
- QA Tester: 1 person
- Project Manager: 1 person

### **Budget Estimation**

| Category | Monthly Cost (IDR) | Notes |
|----------|---------------------|-------|
| Development Team | 30-50 million | 3-5 developers |
| Infrastructure | 3-5 million | VPS, domain, SSL |
| Tools & Services | 2-3 million | GitHub, payment gateway, WhatsApp API |
| **Total (3 months)** | **105-174 million** | Phase 3 only |

---

## ⚠️ Risks & Mitigations

### **Technical Risks**

| Risk | Impact | Probability | Mitigation |
|------|--------|-------------|------------|
| API performance issues | High | Medium | Add caching, rate limiting, pagination |
| Mobile app rejection | High | Low | Follow store guidelines, test thoroughly |
| Payment gateway downtime | High | Low | Multiple payment methods, retry logic |
| Database migration issues | High | Low | Backup, test migrations, rollback plan |

### **Business Risks**

| Risk | Impact | Probability | Mitigation |
|------|--------|-------------|------------|
| User adoption low | High | Medium | Training, documentation, support |
| Scope creep | Medium | High | Change management process, prioritize ruthlessly |
| Budget overrun | Medium | Medium | Regular review, contingency fund |

---

## 🔄 Agile Process

### **Sprint Length**
- **2-3 weeks** per sprint
- **Sprint planning** at start
- **Sprint review** at end
- **Retrospective** after each sprint

### **Ceremonies**
- **Daily Standup** (15 min) - What I did, what's next, blockers
- **Sprint Planning** (2 hours) - Plan upcoming sprint
- **Sprint Review** (1 hour) - Demo completed work
- **Retrospective** (1 hour) - What went well, what to improve

### **Tools**
- **Project Management:** GitHub Projects + Kanban board
- **Version Control:** Git + GitHub
- **CI/CD:** GitHub Actions (planned)
- **Documentation:** Markdown in `/docs` folder
- **Communication:** Slack/WhatsApp + Weekly meetings

---

## 📈 Success Criteria

### **Phase 3 (Mobile Apps) Success Metrics**

| Metric | Target | Measurement |
|--------|--------|-------------|
| Technician App Adoption | 80% of technicians | Active users |
| Work Order Completion Time | < 4 hours | Time from start to complete |
| Offline Mode Usage | 100% | Works without internet |
| Cooperative App DAU/MAU | 50% / 30% | Daily/Monthly active users |
| Payment Success Rate | > 95% | Successful transactions |
| ESS App Adoption | 70% of employees | Attendance check-in rate |

### **Phase 4 (Payment & Notifications) Success Metrics**

| Metric | Target | Measurement |
|--------|--------|-------------|
| Online Payment Rate | 40% of dues payments | % paid via gateway |
| Payment Success Rate | > 95% | Successful transactions |
| WhatsApp Delivery Rate | > 90% | Messages delivered |
| Notification Open Rate | > 60% | Messages opened |
| Response Time Improvement | 50% | Faster approval times |

---

## 🚀 Go-Live Plan

### **Pre-Launch (Week -4 to -1)**
- [ ] Complete all planned features
- [ ] End-to-end testing
- [ ] Security audit
- [ ] Performance testing
- [ ] User acceptance testing (UAT)
- [ ] Documentation completed
- [ ] Training materials prepared

### **Launch Week (Week 0)**
- [ ] Deploy to production
- [ ] Configure DNS & SSL
- [ ] Setup monitoring
- [ ] Initial user training
- [ ] Hypercare period (1 week support)

### **Post-Launch (Week +1 to +4)**
- [ ] Monitor system performance
- [ ] Collect user feedback
- [ ] Bug fixes & improvements
- [ ] Additional training if needed
- [ ] Plan next sprint based on feedback

---

## 📞 Stakeholder Communication

### **Weekly Reports**
- **Progress Update** - Completed tasks, blockers
- **Metrics** - Key performance indicators
- **Risks** - New risks, mitigation status
- **Next Week Plan** - Upcoming tasks

### **Demo Sessions**
- **Bi-weekly Demos** - Show completed features
- **Stakeholder Feedback** - Collect input
- **Prioritization** - Adjust roadmap based on feedback

---

## 🎓 Learning & Improvement

### **Post-Sprint Retrospective**
After each sprint, ask:
1. **What went well?** - Keep doing
2. **What didn't go well?** - Need to improve
3. **What should we do differently?** - Action items

### **Continuous Improvement**
- **Code Reviews** - All code reviewed before merge
- **Testing** - Automated tests for critical paths
- **Documentation** - Keep docs updated
- **Knowledge Sharing** - Team presentations on learnings

---

*Last Updated: May 17, 2026*
