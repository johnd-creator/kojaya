---
title: Antrean Verifikasi Pembayaran
slug: admin-koperasi-payment-queue
summary: Cara memverifikasi pembayaran iuran anggota yang masuk ke antrean.
category: Admin Koperasi · Pembayaran
module: payments
roles:
  - admin_koperasi
permissions:
  - manage_cooperative_payment
permission_mode: all
route_names:
  - cooperative.payments.index
  - cooperative.payments.approve
  - cooperative.payments.bulk-approve
  - cooperative.payments.cancel
risk_level: medium
screenshot_entries:
  - admin-koperasi-payment-queue-desktop
related_articles:
  - anggota-payment-flow
  - admin-koperasi-operational-dashboard
last_reviewed_commit: a6478490
status: published
sort_order: 40
---

# Antrean Verifikasi Pembayaran

## Tujuan

Memandu Admin Koperasi dalam memverifikasi pembayaran iuran
anggota yang masuk ke antrean, sehingga pembayaran dapat
berubah status menjadi **Terverifikasi** dan tercatat di
pembukuan.

## Kapan digunakan

- Ada pembayaran anggota yang berstatus **Menunggu Verifikasi**.
- Akan memproses banyak pembayaran sekaligus pada akhir hari.

## Prasyarat

- Sudah login sebagai Admin Koperasi.
- Memiliki hak akses untuk verifikasi pembayaran.

## Langkah penggunaan

Riwayat pembayaran menggunakan lebar penuh halaman. Untuk mencatat setoran,
klik **Catat Pembayaran** di kanan judul; formulir tampil dalam dialog.
Keterangan halaman tersedia pada ikon **i**. Pada layar sempit, tabel dapat
digeser secara horizontal; di ponsel, pembayaran tampil sebagai daftar kartu.

1. Buka menu **Pembayaran**. Sistem menampilkan daftar
   pembayaran dengan kolom tanggal, anggota, jenis simpanan,
   metode, status, keterangan, dan nominal.
2. Gunakan filter status **Menunggu Verifikasi** untuk melihat
   pembayaran yang belum diproses.
3. Periksa data pembayaran pada setiap baris:
   - **Nominal**: sesuai dengan tagihan anggota.
   - **Metode**: kanal pembayaran yang digunakan anggota.
   - **Anggota**: nama dan data anggota yang membayar.
4. Tekan **Lihat Bukti Transfer** untuk membuka gambar atau PDF di tab browser baru. Akses bukti tetap memerlukan login dan hak akses organisasi.
5. Jika ada pengajuan ganda/tidak valid yang masih menunggu, pilih **Batalkan pengajuan**, isi alasan, lalu konfirmasi. Status menjadi **Dibatalkan**; bukti, nominal dan riwayat tetap disimpan, tanpa perubahan saldo/tagihan.
6. Jika pembayaran valid, tekan ikon centang (**Setujui**).
   Status berubah menjadi **Terverifikasi** dan pembayaran
   tercatat di pembukuan.
7. Untuk memproses banyak pembayaran sekaligus, centang
   baris-baris yang sudah diyakini valid, lalu gunakan
   **Approve Semua** untuk verifikasi massal.

### Bulan tagihan dan tunggakan

Cocokkan bukti dengan periode tagihan. Buku besar mengikuti bulan tagihan, meskipun tanggal transfer berbeda. Nominal persetujuan tidak boleh melebihi sisa tagihan. Pengajuan ganda tidak otomatis dialihkan ke bulan berikutnya.

Iuran wajib jatuh tempo tanggal 5 bulan berikutnya. Periksa antrean sebelum akhir tanggal 5 WIB. Mulai pukul 00.00 WIB tanggal 6, sistem menjadwalkan perubahan tagihan belum lunas menjadi **Gagal bayar**. Tagihan lunas atau gagal tidak dapat dibayar lagi. Jika dana sudah masuk tetapi tagihan gagal, cocokkan mutasi dan bukti lalu minta peninjauan sebelum mengambil tindakan.

### Mencatat pembayaran beberapa bulan

Jika memiliki akses, buka daftar iuran dan pilih **Bayar beberapa bulan**. Pilih anggota, jenis simpanan, **Bulan awal**, dan **Jumlah bulan (1–12)**. Tinjau alokasi per bulan. Misalnya, empat bulan mulai Januari mencakup Januari sampai April. Bulan yang sudah lunas dilewati tanpa menambah Mei.

Cocokkan total dengan dana yang diterima. Isi tanggal penerimaan dan metode pembayaran. Tekan **Konfirmasi uang diterima dan lunasi periode** hanya setelah dana diterima. Simpan kuitansi dan cek tiap periode sebelum mencatat pembayaran lain.

Pembatalan di antrean hanya untuk pengajuan manual berstatus **Menunggu Verifikasi** yang belum dibukukan. Koreksi pembayaran yang sudah terverifikasi tetap mengikuti kewenangan koreksi ledger yang berlaku.

## Hasil yang diharapkan

- Pembayaran yang valid berstatus **Terverifikasi**.
- Pembayaran yang belum dapat diverifikasi tetap berstatus
  **Menunggu Verifikasi** hingga klarifikasi selesai.
- Antrean verifikasi kosong pada akhir hari.

## Status yang mungkin muncul

- **Menunggu Verifikasi**: pembayaran baru masuk, belum
  diproses.
- **Terverifikasi**: pembayaran valid, tercatat di pembukuan.
- **Dibatalkan**: pengajuan manual dibatalkan dengan alasan; tidak menambah saldo/tagihan.

## Kondisi gagal

- Nominal tidak sesuai → hubungi anggota untuk klarifikasi
  selisih.
- Pembayaran belum dapat diverifikasi → biarkan tetap
  berstatus **Menunggu Verifikasi** dan lakukan klarifikasi
  di luar aplikasi.

## Hal yang tidak boleh dilakukan

- Menyetujui pembayaran tanpa memeriksa nominal.
- Menyetujui pembayaran yang jelas tidak valid.
- Mengubah nominal tagihan agar pembayaran menjadi sesuai.
- Memproses pembayaran di luar wewenang tanpa delegasi.

## Handoff

- Pembayaran yang tidak bisa diputuskan → teruskan ke Manajer
  Koperasi.
- Selisih yang berulang dari anggota yang sama → laporkan ke
  Pengurus Koperasi.
- Antrean menumpuk karena sumber daya → koordinasikan dengan
  Manajer Koperasi untuk pembagian tugas.

## Catatan tentang jangkauan fitur

- Fitur penolakan pembayaran terstruktur belum tersedia pada
  halaman pembayaran Kojaya. Pembayaran yang belum dapat
  diverifikasi tetap berstatus **Menunggu Verifikasi**.

## Prosedur terkait

- **Alur Pembayaran Iuran Bulanan** untuk langkah yang
  dilakukan anggota.
- **Dashboard Operasional Admin Koperasi** untuk menemukan
  menu Antrean.
