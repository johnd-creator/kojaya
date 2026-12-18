<script setup lang="ts">
import { computed, ref } from "vue";
import {
  formatCurrency,
  formatCurrencyTotal,
  formatDate,
  formatDateTime,
} from "@/lib/formatters";

export type History = {
  generated_at: string;
  days: {
    day: string;
    revenue: string;
    deposits: string;
    withdrawals: string;
  }[];
  aging: string[];
  shu: { year: number; total: number }[];
};
const props = defineProps<{ history: History }>();
const period = defineModel<number>({ required: true });
const metrics = {
  revenue: "Omzet POS",
  deposits: "Kredit simpanan",
  withdrawals: "Debit simpanan",
};
const metric = ref<keyof typeof metrics>("revenue");
const rows = computed(() => props.history.days.slice(-period.value));
const previous = computed(() =>
  props.history.days.slice(-2 * period.value, -period.value),
);
const peak = computed(() =>
  Math.max(1, ...rows.value.map((row) => Math.abs(Number(row[metric.value])))),
);
const selected = ref<string>();
const current = computed(
  () =>
    rows.value.find((row) => row.day === selected.value) ?? rows.value.at(-1),
);
const ageLabels = ["1–30 hari", "31–60 hari", "Lebih dari 60 hari"];
const maximumAge = computed(() =>
  Math.max(...props.history.aging.map(Number), 1),
);
</script>
<template>
  <section
    class="col-span-full grid min-w-0 gap-4 xl:grid-cols-3"
    aria-label="Riwayat keuangan"
  >
    <div class="min-w-0 rounded-2xl border bg-card p-4 sm:p-6 xl:col-span-2">
      <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="text-lg font-semibold">Tren harian</h2>
          <p class="text-xs text-muted-foreground">
            Diperbarui {{ formatDateTime(history.generated_at) }}
          </p>
        </div>
        <select
          v-model.number="period"
          aria-label="Periode tren"
          class="min-h-10 rounded-lg border bg-background px-3 text-sm"
        >
          <option v-for="n in [7, 14, 30]" :key="n" :value="n">
            {{ n }} hari terakhir
          </option>
        </select>
      </header>
      <div class="mt-4 grid gap-2 sm:grid-cols-3">
        <button
          v-for="(label, key) in metrics"
          :key="key"
          type="button"
          :aria-pressed="metric === key"
          @click="metric = key"
          class="min-w-0 rounded-xl border p-3 text-left text-sm aria-pressed:border-emerald-600 aria-pressed:bg-emerald-50 dark:aria-pressed:bg-emerald-950"
        >
          {{ label }}
          <strong class="block tabular-nums [overflow-wrap:anywhere]">{{
            formatCurrencyTotal(rows.map((day) => day[key]))
          }}</strong>
        </button>
      </div>
      <p class="mt-3 text-sm text-muted-foreground">
        Periode sebelumnya ({{ period }} hari) ·
        {{ formatCurrencyTotal(previous.map((day) => day[metric])) }}
      </p>
      <div class="mt-3 overflow-x-auto">
        <div
          class="flex h-36 items-end gap-1 border-b bg-linear-to-t from-muted/40 to-transparent"
          :style="{ minWidth: period * 24 + 'px' }"
        >
          <button
            v-for="row in rows"
            :key="row.day"
            class="group flex h-full flex-1 items-end justify-center focus-visible:outline-2"
            type="button"
            :aria-label="
              formatDate(row.day) +
              ' ' +
              metrics[metric] +
              ' ' +
              formatCurrency(row[metric])
            "
            :aria-pressed="current?.day === row.day"
            @focus="selected = row.day"
            @click="selected = row.day"
            @pointerenter="selected = row.day"
          >
            <span
              class="block min-h-px w-full max-w-10 rounded-t bg-emerald-600 group-aria-pressed:bg-emerald-900 dark:group-aria-pressed:bg-emerald-300"
              :style="{
                height: (Math.abs(Number(row[metric])) / peak) * 100 + '%',
              }"
            />
          </button>
        </div>
      </div>
      <div
        class="mt-2 flex justify-between text-xs text-muted-foreground"
        v-if="rows.length"
      >
        <span>{{ formatDate(rows[0].day) }}</span
        ><span>{{ formatDate(rows[rows.length - 1].day) }}</span>
      </div>
      <p v-if="current" class="mt-3 text-sm" aria-live="polite">
        {{ formatDate(current.day) }} · {{ metrics[metric] }}
        <strong class="tabular-nums">{{
          formatCurrency(current[metric])
        }}</strong>
      </p>
      <details class="mt-3 text-sm">
        <summary class="cursor-pointer font-medium">Rincian per hari</summary>
        <div class="mt-2 overflow-auto">
          <table class="w-full text-right">
            <thead>
              <tr>
                <th class="text-left">Tanggal</th>
                <th v-for="label in metrics" :key="label" class="px-2">
                  {{ label }}
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="row.day" class="border-t">
                <th class="text-left font-normal">{{ formatDate(row.day) }}</th>
                <td v-for="(_, key) in metrics" :key="key" class="px-2 py-2">
                  {{ formatCurrency(row[key]) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </details>
    </div>
    <aside class="min-w-0 rounded-2xl border bg-card p-5">
      <h2 class="font-semibold">Umur tunggakan iuran</h2>
      <p class="mt-1 text-xs text-muted-foreground">
        Sisa tagihan yang sudah jatuh tempo hingga hari ini
      </p>
      <p
        class="mt-3 text-xl font-semibold tabular-nums [overflow-wrap:anywhere]"
      >
        {{ formatCurrencyTotal(history.aging) }}
      </p>
      <div v-for="(balance, i) in history.aging" :key="i" class="mt-5">
        <div class="flex flex-wrap justify-between gap-1 text-sm">
          <span>{{ ageLabels[i] }}</span
          ><strong class="tabular-nums">{{ formatCurrency(balance) }}</strong>
        </div>
        <div class="mt-2 h-2 rounded-full bg-muted">
          <div
            class="h-full rounded-full"
            :class="['bg-amber-500', 'bg-orange-600', 'bg-rose-700'][i]"
            :style="{ width: (Number(balance) / maximumAge) * 100 + '%' }"
          />
        </div>
      </div>
      <div v-if="history.shu.length" class="mt-6 border-t pt-4">
        <h3 class="font-semibold">SHU periode ditutup</h3>
        <p
          v-for="item in history.shu"
          :key="item.year"
          class="mt-2 flex flex-wrap justify-between text-sm"
        >
          {{ item.year }} <strong>{{ formatCurrency(item.total) }}</strong>
        </p>
      </div>
    </aside>
  </section>
</template>
