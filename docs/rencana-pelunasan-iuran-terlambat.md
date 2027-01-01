# Pelunasan Simpanan Wajib setelah tanggal 5

## Tujuan dan batas

System Admin dapat mencatat penerimaan manual lintas organisasi untuk anggota aktif. Contohnya, iuran Desember yang jatuh tempo 5 Januari dapat dilunasi pada 6 Januari WIB. Tanggal jatuh tempo dan penanda gagal bayar otomatis tetap berlaku. Tidak ada pendebitan otomatis atau perubahan akses aplikasi anggota.

## Langkah pelaksanaan

1. Gunakan daftar Tagihan Iuran, filter semua periode dan Gagal Bayar, serta pencarian nama atau nomor anggota. Tampilkan organisasi pada baris dan dialog agar nama serupa mudah dibedakan.
2. Sediakan tombol **Terima pelunasan** khusus System Admin dengan izin kelola iuran dan pembayaran. Cakupan lintas unit tetap mengikuti `view_cooperative_all`. Periksa tanggal server meskipun penjadwal belum berjalan.
3. Konfirmasikan anggota, unit, periode, jatuh tempo, sisa penuh, metode, dan alasan. Catat penerimaan pada hari transaksi WIB. Proses satu tagihan per konfirmasi agar pembayaran sebagian sebelumnya tidak terhitung dua kali.
4. Kunci data dan periksa kembali kepemilikan, nominal, status, periode terkunci, serta pembayaran lain yang masih diproses. Tolak perubahan sejak dialog dibuka. Gunakan transaksi persetujuan, buku besar, kuitansi, dan audit yang ada. Ubah langsung menjadi PAID tanpa membuka ulang tagihan.
5. Uji batas tanggal 5 dan 6, lintas unit, hak akses, permintaan berulang, saldo, kuitansi, audit dan kegagalan transaksi. Periksa tampilan, tipe dan build.

## Kriteria penerimaan

Hanya satu penerimaan sebesar sisa tagihan yang masuk ke unit anggota. Bila gagal, tidak ada perubahan finansial. Pembayaran biasa dan API anggota tetap menolak status FAILED. Tidak ada migrasi atau pembaruan massal data lama.
