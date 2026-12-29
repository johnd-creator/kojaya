<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import { ArrowLeft, ChevronDown, Search, ZoomIn } from "lucide-vue-next";
import { computed, ref } from "vue";
import PageContainer from "@/components/PageContainer.vue";
import { index } from "@/routes/documentation";

const topics = [
  {
    title: "Masuk ke akun anggota",
    steps: [
      "Buka KojayaApp. Isi Email dengan alamat yang terdaftar di koperasi, lalu masukkan Kata Sandi. Centang Ingat perangkat ini hanya di ponsel pribadi.",
      "Ketuk Masuk. Jika memilih Masuk dengan Google, gunakan akun yang terhubung ke keanggotaan Anda. Jika pilihan Google tidak tersedia, gunakan email dan kata sandi.",
      "Anggota aktif akan masuk ke beranda. Jika muncul permintaan verifikasi, ikuti panduan aktivasi di bawah. Jika akun tidak dikenali, minta Admin Koperasi memeriksa email terdaftar.",
    ],
    screens: [["login", "Formulir masuk anggota dengan email atau Google"]],
  },
  {
    title: "Melengkapi data dan memeriksa aktivasi",
    steps: [
      "Di layar Selamat datang di KojayaApp, lihat langkah yang masih bertanda Belum. Ketuk Lanjut ke Beranda jika tombolnya tersedia.",
      "Buka Profil → Lengkapi Data Keanggotaan. Periksa data diri dan kontak, lengkapi kolom wajib, lalu kirim untuk diperiksa. Ikuti petunjuk koperasi untuk simpanan pokok dan tanda tangan bila diminta.",
      "Jika pengajuan sedang diperiksa, ketuk Periksa Status. Jika ditolak, baca alasannya dan perbaiki data sesuai arahan. Hubungi admin bila akun tetap tidak aktif.",
    ],
    screens: [
      [
        "onboarding_required",
        "Daftar langkah aktivasi yang selesai dan belum selesai",
      ],
      [
        "onboarding_waiting",
        "Pengajuan sedang diperiksa dan tombol Periksa Status",
      ],
    ],
  },
  {
    title: "Mengenal beranda dan notifikasi",
    steps: [
      "Cek nama akun dan Total Simpanan. Ketuk ikon mata untuk menyembunyikan atau menampilkan saldo.",
      "Gunakan Aksi Cepat untuk membuka Bayar Iuran, Simpanan, Pinjaman, atau Transaksi. Lihat Aktivitas Terakhir untuk memeriksa perubahan terbaru.",
      "Ketuk ikon lonceng di kanan atas untuk membaca pemberitahuan. Atur preferensi melalui Profil → Pengaturan Notifikasi.",
    ],
    note: "Poin, Kopi, Toko, dan Saldo Toko masih dalam pengembangan. Pintasannya bisa terlihat meskipun transaksi belum tersedia.",
    screens: [
      ["dashboard", "Beranda anggota dengan saldo dan Aksi Cepat"],
      ["notifications", "Pemberitahuan dan penanda pesan belum dibaca"],
    ],
  },
  {
    title: "Melihat saldo dan mutasi simpanan",
    steps: [
      "Ketuk Simpanan. Bandingkan Total Simpanan dengan rincian pokok, wajib, sukarela, dan khusus. Ketuk Perbarui simpanan untuk memuat data terbaru.",
      "Di Kelola simpanan, buka Buku Besar. Pilih jenis simpanan dan cocokkan tanggal serta nominal setoran atau penarikan.",
      "Untuk mengajukan penarikan dana sukarela, pilih Tarik Simpanan. Periksa saldo yang tersedia dan nominal sebelum mengirim permintaan.",
    ],
    screens: [
      ["savings", "Rincian saldo dan iuran belum lunas"],
      ["savings_ledger", "Buku Besar dengan filter jenis simpanan"],
    ],
  },
  {
    title: "Membayar iuran lewat transfer atau QRIS",
    steps: [
      "Dari beranda pilih Bayar Iuran, atau buka Simpanan → Lihat Tagihan Iuran. Pilih Belum Bayar atau Sebagian, lalu ketuk tagihan yang sesuai.",
      "Periksa periode, jatuh tempo, dan sisa tagihan. Ketuk Bayar. Di layar Bayar Tagihan, periksa Jumlah Dibayar dan pilih Transfer bank atau QRIS.",
      "Untuk transfer, cocokkan rekening dan penerima di aplikasi bank dengan informasi di KojayaApp. Untuk QRIS, pindai kode di aplikasi pembayaran. Jika memakai satu ponsel, simpan tangkapan layar QRIS lalu pilih dari galeri jika didukung.",
      "Periksa penerima dan nominal sebelum mengonfirmasi. Setelah berhasil, simpan bukti transaksi. Kembali ke KojayaApp dan isi Tanggal Bayar sesuai transaksi.",
      "Ketuk Pilih Berkas Bukti. Lampirkan bukti transaksi yang terbaca dalam format JPG, PNG, atau PDF hingga 4 MB. Ketuk Kirim Bukti Pembayaran sekali dan tunggu konfirmasi.",
    ],
    note: "Bukti yang terkirim masih perlu diverifikasi koperasi. Jika koneksi terputus, cek Riwayat Pembayaran sebelum mengirim ulang. Jangan transfer dua kali.",
    screens: [
      ["savings", "Pintu masuk Lihat Tagihan Iuran di halaman Simpanan"],
      ["payment_history", "Riwayat setelah bukti pembayaran dikirim"],
    ],
  },
  {
    title: "Memeriksa pembayaran dan menangani gagal bayar",
    steps: [
      "Buka Simpanan → Riwayat Pembayaran. Pilih pembayaran untuk melihat detail. Menunggu berarti bukti masih diperiksa. Setelah disetujui, cocokkan nominal di Buku Besar dan cek apakah tagihan sudah Lunas.",
      "Iuran wajib jatuh tempo tanggal 5 bulan berikutnya. Contohnya, iuran Desember 2026 jatuh tempo 5 Januari 2027. Mulai 6 Januari pukul 00.00 WIB, sistem menjadwalkan perubahan tagihan yang belum lunas menjadi Gagal Dibayar.",
      "Di Tagihan Iuran pilih Gagal, lalu buka detailnya. Tagihan gagal tidak dapat dibayar lagi. Jika Anda sudah transfer atau bukti masih menunggu, hubungi Admin Koperasi dengan periode, tanggal, nominal, dan nomor referensi.",
    ],
    note: "Kirim bukti lebih awal agar ada waktu untuk verifikasi. Jika transaksi ditolak atau saldo belum sesuai, simpan bukti asli untuk pengecekan.",
    screens: [
      ["dues", "Filter Gagal pada daftar tagihan"],
      ["dues_detail_failed", "Detail tagihan gagal tanpa tombol Bayar"],
    ],
  },
  {
    title: "Memantau pinjaman dan transaksi",
    steps: [
      "Pilih Pinjaman dari beranda. Buka pinjaman yang ingin diperiksa dan lihat statusnya. Jika jadwal angsuran tersedia, cocokkan tanggal dan jumlah angsuran.",
      "Kembali ke beranda dan pilih Transaksi. Cocokkan tanggal, nominal, serta status dengan bukti yang Anda simpan.",
      "Jika ada selisih, catat nomor referensi dan hubungi Admin Koperasi. Pengajuan pinjaman baru dan restrukturisasi melalui Android masih dalam pengembangan.",
    ],
    screens: [
      ["loans", "Daftar pinjaman dengan status persetujuan"],
      ["transactions_list", "Riwayat transaksi anggota"],
    ],
  },
  {
    title: "Mengelola profil, kartu anggota, dan keluar",
    steps: [
      "Ketuk ikon profil di kanan atas beranda. Pilih Edit Profil untuk memperbarui data yang dapat diubah, lalu simpan dan cek kembali.",
      "Buka Kartu Anggota untuk melihat identitas digital, Status Pengajuan untuk memantau proses keanggotaan, atau Sisa Hasil Usaha untuk melihat riwayat pembagian SHU.",
      "Pilih Keluar untuk mengakhiri sesi pada ponsel ini. Jika ponsel lain hilang atau tidak lagi digunakan, pilih Keluar Semua Perangkat dari perangkat yang masih bisa Anda akses.",
    ],
    note: "Jika perlu bantuan, hubungi Admin Koperasi melalui kanal resmi. Jangan sertakan kata sandi, PIN, atau kode OTP.",
    screens: [["profile", "Profil dan menu keanggotaan"]],
  },
];
const query = ref("");
const visible = computed(() =>
  topics.filter((topic) =>
    [topic.title, ...topic.steps, topic.note]
      .join(" ")
      .toLowerCase()
      .includes(query.value.trim().toLowerCase()),
  ),
);
const dialog = ref<HTMLDialogElement>();
const selected = ref<string[]>([]);
function enlarge(screen: string[]) {
  selected.value = screen;
  dialog.value?.showModal();
}
function imageUrl(id: string) {
  return "/docs/user-guide/android/" + id + ".png";
}
</script>

<template>
  <PageContainer variant="list" class="max-w-4xl">
    <Link
      :href="index.url()"
      class="inline-flex items-center gap-2 text-sm font-medium text-emerald-700 hover:underline dark:text-emerald-300"
      ><ArrowLeft class="size-4" aria-hidden="true" />Kembali ke Pusat
      Panduan</Link
    >
    <header class="space-y-2">
      <p class="text-sm font-medium text-emerald-700 dark:text-emerald-300">
        KojayaApp · Anggota
      </p>
      <h1 class="text-3xl font-semibold tracking-tight">Panduan Android</h1>
      <p class="text-sm leading-6 text-muted-foreground">
        Pilih topik untuk membuka langkah penggunaan. Ketuk gambar untuk
        memperbesar. Data dan nominal pada contoh layar hanya ilustrasi.
      </p>
    </header>
    <label
      class="flex items-center gap-3 rounded-xl border bg-background px-4 focus-within:ring-2 focus-within:ring-ring"
    >
      <Search
        class="size-5 shrink-0 text-muted-foreground"
        aria-hidden="true"
      />
      <input
        v-model="query"
        type="search"
        aria-label="Cari panduan Android"
        placeholder="Cari topik, misalnya QRIS atau pinjaman"
        class="min-w-0 grow bg-transparent py-3 text-sm outline-none"
      />
    </label>
    <div class="divide-y rounded-xl border bg-card text-card-foreground">
      <details v-for="topic in visible" :key="topic.title" class="group">
        <summary
          class="flex cursor-pointer list-none items-center gap-3 rounded-lg p-4 font-medium hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring sm:p-5"
        >
          <span
            class="text-sm font-semibold tabular-nums text-emerald-700 dark:text-emerald-300"
            >{{ String(topics.indexOf(topic) + 1).padStart(2, "0") }}</span
          >
          <span class="flex-1">{{ topic.title }}</span>
          <ChevronDown
            class="size-5 shrink-0 group-open:rotate-180"
            aria-hidden="true"
          />
        </summary>
        <div class="space-y-5 px-5 pb-6 sm:px-10">
          <ol
            class="list-decimal space-y-3 pl-5 text-sm leading-6 marker:font-semibold"
          >
            <li v-for="step in topic.steps" :key="step" class="pl-1">
              {{ step }}
            </li>
          </ol>
          <p
            v-if="topic.note"
            class="rounded-lg bg-muted p-4 text-sm leading-6"
          >
            {{ topic.note }}
          </p>
          <div
            class="flex flex-wrap justify-center gap-5 rounded-xl bg-muted/50 p-4"
          >
            <button
              v-for="screen in topic.screens"
              :key="screen[0]"
              type="button"
              class="w-52 rounded-xl text-left hover:underline focus-visible:ring-2 focus-visible:ring-ring"
              :aria-label="'Perbesar gambar ' + screen[1]"
              @click="enlarge(screen)"
            >
              <img
                :src="imageUrl(screen[0])"
                :alt="screen[1]"
                loading="lazy"
                class="w-full rounded-xl border"
              />
              <span class="mt-2 flex items-start gap-2 text-xs leading-5"
                ><ZoomIn class="mt-0.5 size-4 shrink-0" aria-hidden="true" />{{
                  screen[1]
                }}</span
              >
            </button>
          </div>
        </div>
      </details>
      <div v-if="!visible.length" class="space-y-2 p-6 text-center">
        <p role="status">Topik tidak ditemukan.</p>
        <button class="font-medium underline" @click="query = ''">
          Tampilkan semua topik
        </button>
      </div>
    </div>
    <dialog
      ref="dialog"
      aria-label="Contoh layar Android"
      class="m-auto max-h-[94dvh] max-w-[94vw] rounded-2xl bg-background p-3 text-foreground backdrop:bg-black/70"
      @click.self="dialog?.close()"
    >
      <form method="dialog" class="mb-2 text-right">
        <button class="rounded-lg border px-4 py-2 text-sm font-medium">
          Tutup
        </button>
      </form>
      <img
        v-if="selected.length"
        :src="imageUrl(selected[0])"
        :alt="selected[1]"
        class="mx-auto max-h-[78dvh] max-w-full rounded-lg object-contain"
      />
    </dialog>
  </PageContainer>
</template>
