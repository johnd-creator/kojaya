<script setup lang="ts">
import { Deferred, Head, Link } from "@inertiajs/vue3";
import { ref } from "vue";
import FinancialHistory from "@/components/dashboard/FinancialHistory.vue";
import type { History } from "@/components/dashboard/FinancialHistory.vue";
import Skeleton from "@/components/ui/skeleton/Skeleton.vue";
import { useCan } from "@/composables/useCan";
import AppLayout from "@/layouts/AppLayout.vue";
import { formatCurrency } from "@/lib/formatters";
import { index as posReports } from "@/routes/cooperative/pos/reports";
import { index } from "@/routes/cooperative/reports";

type ReportSummary = {
  active_members: number;
  saving_balance: number;
  member_credit_balance: number;
  unpaid_dues: number;
  today_sales: number;
  monthly_sales: number;
  low_stock_products: number;
  annual_pos_profit: number;
  annual_pos_points: number;
  latest_shu_year: number | null;
  latest_shu_total: number;
};

const { can } = useCan();
const props = defineProps<{ summary?: ReportSummary; history?: History }>();
const period = ref(7);
const indicators: Array<[keyof ReportSummary, string]> = [
  ["active_members", "Anggota aktif"],
  ["saving_balance", "Saldo simpanan (Rp)"],
  ["member_credit_balance", "Kredit anggota (Rp)"],
  ["unpaid_dues", "Nilai awal tagihan belum lunas (Rp)"],
  ["today_sales", "Omzet hari ini (Rp)"],
  ["monthly_sales", "Omzet bulan ini (Rp)"],
  ["low_stock_products", "Produk stok menipis"],
  ["annual_pos_profit", "Laba POS tahun ini (Rp)"],
  ["annual_pos_points", "Poin POS tahun ini"],
  ["latest_shu_year", "Tahun SHU terakhir"],
  ["latest_shu_total", "Dana SHU terakhir (Rp)"],
];
function downloadSummary() {
  const summary = props.summary;
  if (!summary) return;
  const lines = indicators.map(([key, label]) =>
    [label, summary[key] == null ? "" : Number(summary[key])].join(","),
  );
  if (props.history) {
    lines.push("", "Tanggal,Omzet POS,Kredit simpanan,Debit simpanan");
    for (const row of props.history.days.slice(-period.value))
      lines.push(
        [row.day, row.revenue, row.deposits, row.withdrawals].join(","),
      );
    lines.push("", "Umur tunggakan (hari),Sisa tagihan");
    props.history.aging.forEach((amount, i) =>
      lines.push([["1-30", "31-60", ">60"][i], amount].join(",")),
    );
  }
  const url = URL.createObjectURL(
    new Blob(["Indikator,Nilai\r\n" + lines.join("\r\n")], {
      type: "text/csv;charset=utf-8",
    }),
  );
  const link = document.createElement("a");
  link.href = url;
  link.download = "laporan-koperasi.csv";
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
</script>

<template>
  <Head title="Laporan Koperasi" />
  <AppLayout
    :breadcrumbs="[
      { title: 'Koperasi', href: '#' },
      { title: 'Laporan', href: index().url },
    ]"
  >
    <div class="flex min-w-0 w-full flex-col gap-5 p-4 sm:p-6">
      <div>
        <div class="flex flex-wrap items-center justify-between gap-3">
          <h1 class="text-2xl font-bold tracking-tight">Laporan Koperasi</h1>
          <div class="flex flex-wrap items-center gap-3">
            <Link
              v-if="can('view_pos_reports')"
              :href="posReports().url"
              class="text-sm font-medium text-emerald-800 dark:text-emerald-300"
              >Tren harian dan produk terlaris →</Link
            >
            <button
              type="button"
              :disabled="!summary"
              class="rounded-lg border px-4 py-2 text-sm font-medium disabled:opacity-50"
              @click="downloadSummary"
            >
              Unduh CSV
            </button>
          </div>
        </div>
        <p class="mt-1 text-sm text-zinc-500">
          Ringkasan anggota, simpanan, tunggakan, POS toko, dan SHU tahunan.
        </p>
      </div>

      <Deferred data="summary">
        <template #fallback>
          <div aria-live="polite" class="sr-only">
            Memuat ringkasan laporan koperasi.
          </div>
          <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <Skeleton v-for="i in 11" :key="i" class="h-[108px] rounded-xl" />
          </div>
        </template>

        <div v-if="summary" class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
          <FinancialHistory
            v-if="history"
            v-model="period"
            :history="history"
          />
          <section class="col-span-full rounded-xl border bg-card p-5">
            <h2 class="mb-3 font-semibold">Kontribusi penjualan hari ini</h2>
            <template
              v-if="
                Number(summary.monthly_sales) > 0 &&
                Number(summary.today_sales) >= 0 &&
                Number(summary.today_sales) <= Number(summary.monthly_sales)
              "
            >
              <div
                class="flex flex-wrap items-baseline justify-between gap-2 tabular-nums"
              >
                <span
                  >{{ formatCurrency(summary.today_sales) }} dari
                  {{ formatCurrency(summary.monthly_sales) }} bulan ini</span
                >
                <strong>{{
                  (summary.today_sales / summary.monthly_sales).toLocaleString(
                    "id-ID",
                    { style: "percent", maximumFractionDigits: 1 },
                  )
                }}</strong>
              </div>
              <progress
                class="mt-2 h-3 w-full accent-emerald-700"
                :value="summary.today_sales"
                :max="summary.monthly_sales"
                aria-label="Bagian penjualan hari ini dari omzet bulan ini"
              />
            </template>
            <p v-else class="text-sm text-muted-foreground">
              Perbandingan omzet belum tersedia.
            </p>
          </section>
          <div
            class="rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 p-5 dark:bg-zinc-900"
          >
            <div class="text-sm text-zinc-500">Anggota Aktif</div>
            <div
              class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere]"
            >
              {{ summary.active_members }}
            </div>
          </div>
          <div
            class="rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 p-5 dark:bg-zinc-900"
          >
            <div class="text-sm text-zinc-500">Saldo Simpanan</div>
            <div
              class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere]"
            >
              {{ formatCurrency(summary.saving_balance) }}
            </div>
          </div>
          <div
            class="rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 p-5 dark:bg-zinc-900"
          >
            <div class="text-sm text-zinc-500">Kredit Anggota</div>
            <div
              class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere]"
            >
              {{ formatCurrency(summary.member_credit_balance) }}
            </div>
          </div>
          <div
            class="rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 p-5 dark:bg-zinc-900"
          >
            <div class="text-sm text-zinc-600 dark:text-zinc-400">
              Nilai awal tagihan belum lunas
            </div>
            <div
              class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere]"
            >
              {{ formatCurrency(summary.unpaid_dues) }}
            </div>
            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">
              Sebelum dikurangi pembayaran sebagian, termasuk tagihan yang belum
              jatuh tempo.
            </p>
          </div>
          <div
            class="rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 p-5 dark:bg-zinc-900"
          >
            <div class="text-sm text-zinc-500">Omzet Hari Ini</div>
            <div
              class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere]"
            >
              {{ formatCurrency(summary.today_sales) }}
            </div>
          </div>
          <div
            class="rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 p-5 dark:bg-zinc-900"
          >
            <div class="text-sm text-zinc-500">Omzet Bulan Ini</div>
            <div
              class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere]"
            >
              {{ formatCurrency(summary.monthly_sales) }}
            </div>
          </div>
          <div
            class="rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 p-5 dark:bg-zinc-900"
          >
            <div class="text-sm text-zinc-500">Produk Stok Menipis</div>
            <div
              class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere]"
            >
              {{ summary.low_stock_products }}
            </div>
          </div>
          <div
            class="rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 p-5 dark:bg-zinc-900"
          >
            <div class="text-sm text-zinc-500">Laba POS Tahun Ini</div>
            <div
              class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere]"
            >
              {{ formatCurrency(summary.annual_pos_profit) }}
            </div>
          </div>
          <div
            class="rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 p-5 dark:bg-zinc-900"
          >
            <div class="text-sm text-zinc-500">Poin POS Tahun Ini</div>
            <div
              class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere]"
            >
              {{ summary.annual_pos_points }}
            </div>
          </div>
          <div
            class="rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 p-5 dark:bg-zinc-900"
          >
            <div class="text-sm text-zinc-500">SHU Terakhir Ditutup</div>
            <div
              class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere]"
            >
              {{ summary.latest_shu_year ?? "-" }}
            </div>
          </div>
          <div
            class="rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 p-5 dark:bg-zinc-900"
          >
            <div class="text-sm text-zinc-500">Dana SHU Terakhir</div>
            <div
              class="mt-2 text-xl font-semibold tabular-nums [overflow-wrap:anywhere]"
            >
              {{ formatCurrency(summary.latest_shu_total) }}
            </div>
          </div>
        </div>
      </Deferred>
    </div>
  </AppLayout>
</template>
