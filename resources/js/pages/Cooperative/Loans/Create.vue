<script setup lang="ts">
import { Head, Link, useForm, usePage } from "@inertiajs/vue3";
import { computed, ref, watch } from "vue";
import ConfirmDialog from "@/components/ConfirmDialog.vue";
import PageContainer from "@/components/PageContainer.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/AppLayout.vue";
import { formatCurrency, formatDate } from "@/lib/formatters";
import { calculator, index, store } from "@/routes/cooperative/loans";

const props = defineProps<{ members: any[]; loanTypes: any[] }>();

const page = usePage();
const form = useForm({
  cooperative_member_id: "",
  loan_type_id: "",
  principal_amount: 1000000,
  term_months: 12,
  first_due_date: new Date(new Date().setMonth(new Date().getMonth() + 1))
    .toISOString()
    .slice(0, 10),
  purpose: "",
  notes: "",
});

const selectedLoanType = () =>
  props.loanTypes.find(
    (loanType) => String(loanType.id) === String(form.loan_type_id),
  );

const reviewing = ref(false);
const estimate = ref<{
  installment_amount: number;
  total_interest_amount: number;
  admin_fee: number;
  total_amount: number;
} | null>(null);
const estimateMessage = ref("");
const calculationLink = computed(
  () =>
    calculator({
      query: form.loan_type_id
        ? {
            loan_type_id: form.loan_type_id,
            principal_amount: form.principal_amount,
            term_months: form.term_months,
            first_due_date: form.first_due_date,
          }
        : {},
    }).url,
);
watch(calculationLink, (url, _, cleanup) => {
  estimate.value = null;
  estimateMessage.value = "";
  if (
    !form.loan_type_id ||
    !form.first_due_date ||
    Number(form.principal_amount) < 1 ||
    !Number.isInteger(Number(form.term_months)) ||
    form.term_months < 1
  )
    return;
  const controller = new AbortController();
  estimateMessage.value = "Menghitung simulasi…";
  const timer = setTimeout(async () => {
    try {
      const response = await fetch(url, {
        signal: controller.signal,
        redirect: "error",
        headers: {
          "X-Inertia": "true",
          "X-Inertia-Version": page.version ?? "",
          "X-Inertia-Partial-Component": "Cooperative/Loans/Calculator",
          "X-Inertia-Partial-Data": "preview",
          "X-Requested-With": "XMLHttpRequest",
          Accept: "application/json",
        },
      });
      if (!response.ok) throw new Error();
      const data = await response.json();
      if (controller.signal.aborted) return;
      if (
        data.component !== "Cooperative/Loans/Calculator" ||
        !data.props?.preview
      )
        throw new Error();
      estimate.value = data.props.preview;
      estimateMessage.value = "";
    } catch {
      if (!controller.signal.aborted)
        estimateMessage.value =
          "Simulasi belum tersedia. Periksa isian atau buka kalkulator.";
    }
  }, 450);
  cleanup(() => {
    clearTimeout(timer);
    controller.abort();
  });
});
const submit = () => {
  if (form.processing || !reviewing.value) return;
  form.post(store().url, {
    onFinish: () => {
      reviewing.value = false;
    },
  });
};
</script>

<template>
  <Head title="Pengajuan Pinjaman" />

  <AppLayout
    :breadcrumbs="[
      { title: 'Koperasi', href: '#' },
      { title: 'Pinjaman', href: index().url },
      { title: 'Pengajuan Baru', href: '#' },
    ]"
  >
    <PageContainer variant="form" class="max-w-none">
      <form class="grid gap-6" @submit.prevent="reviewing = true">
        <div
          class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between"
        >
          <div>
            <h1 class="text-3xl font-bold tracking-tight">
              Pengajuan Pinjaman
            </h1>
            <p class="mt-1 text-sm text-zinc-500">
              Buat pengajuan pinjaman anggota dan hitung simulasi angsuran
              sebelum persetujuan.
            </p>
          </div>
          <Button as-child variant="outline"
            ><a
              :href="calculationLink"
              target="_blank"
              rel="noopener noreferrer"
              >Buka Kalkulator<span class="sr-only"> di tab baru</span></a
            ></Button
          >
        </div>

        <div
          class="grid gap-4 rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 p-6 dark:bg-zinc-900 md:grid-cols-2"
        >
          <label class="space-y-1">
            <span class="text-sm">Anggota</span>
            <select
              v-model="form.cooperative_member_id"
              required
              class="h-10 w-full rounded-md border bg-white px-3 text-sm dark:bg-zinc-950"
            >
              <option value="">Pilih anggota</option>
              <option
                v-for="member in members"
                :key="member.id"
                :value="member.id"
              >
                {{ member.member_no }} - {{ member.name }}
              </option>
            </select>
          </label>

          <label class="space-y-1">
            <span class="text-sm">Tipe Pinjaman</span>
            <select
              v-model="form.loan_type_id"
              required
              class="h-10 w-full rounded-md border bg-white px-3 text-sm dark:bg-zinc-950"
            >
              <option value="">Pilih tipe</option>
              <option
                v-for="loanType in loanTypes"
                :key="loanType.id"
                :value="loanType.id"
              >
                {{ loanType.name }}
              </option>
            </select>
          </label>

          <label class="space-y-1">
            <span class="text-sm">Nominal Pokok</span>
            <Input
              v-model="form.principal_amount"
              type="number"
              min="1"
              step="1"
              required
            />
            <span
              class="block text-sm font-semibold tabular-nums"
              aria-live="polite"
              >{{ formatCurrency(form.principal_amount || 0) }}</span
            >
          </label>

          <label class="space-y-1">
            <span class="text-sm">Tenor (bulan)</span>
            <Input v-model="form.term_months" type="number" min="1" required />
          </label>

          <label class="space-y-1">
            <span class="text-sm">Jatuh Tempo Pertama</span>
            <Input v-model="form.first_due_date" type="date" required />
          </label>

          <div
            class="rounded-md border bg-zinc-50 p-4 text-sm dark:bg-zinc-950/40"
          >
            <div class="font-medium">Ringkasan Tipe</div>
            <div
              class="mt-2 space-y-1 text-zinc-600 dark:text-zinc-300"
              v-if="selectedLoanType()"
            >
              <div>Bunga: {{ selectedLoanType()?.interest_rate }}% / bulan</div>
              <div>
                Biaya admin: {{ formatCurrency(selectedLoanType()?.admin_fee) }}
              </div>
              <div>
                Denda telat:
                {{ formatCurrency(selectedLoanType()?.late_fee_per_day) }} /
                hari
              </div>
            </div>
            <div v-else class="mt-2 text-zinc-500">
              Pilih tipe pinjaman untuk melihat parameternya.
            </div>
          </div>

          <section class="md:col-span-2" aria-live="polite">
            <p v-if="estimateMessage" class="text-sm text-muted-foreground">
              {{ estimateMessage }}
            </p>
            <div v-if="estimate" class="rounded-xl border bg-muted/40 p-4">
              <h2 class="font-semibold">Simulasi angsuran</h2>
              <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
                <div
                  v-for="(amount, label) in {
                    'Angsuran per bulan': estimate.installment_amount,
                    'Total bunga': estimate.total_interest_amount,
                    'Biaya administrasi': estimate.admin_fee,
                    'Total pinjaman': estimate.total_amount,
                  }"
                  :key="label"
                >
                  <dt>{{ label }}</dt>
                  <dd
                    class="font-semibold tabular-nums [overflow-wrap:anywhere]"
                  >
                    {{ formatCurrency(amount) }}
                  </dd>
                </div>
              </dl>
            </div>
          </section>
          <label class="space-y-1 md:col-span-2">
            <span class="text-sm">Tujuan Pinjaman</span>
            <textarea
              v-model="form.purpose"
              class="min-h-24 w-full rounded-md border bg-white px-3 py-2 text-sm dark:bg-zinc-950"
            />
          </label>

          <label class="space-y-1 md:col-span-2">
            <span class="text-sm">Catatan Internal</span>
            <textarea
              v-model="form.notes"
              class="min-h-20 w-full rounded-md border bg-white px-3 py-2 text-sm dark:bg-zinc-950"
            />
          </label>
        </div>

        <ul
          v-if="form.hasErrors"
          role="alert"
          class="text-sm text-red-700 dark:text-red-300"
        >
          <li v-for="(error, field) in form.errors" :key="field">
            {{ error }}
          </li>
        </ul>
        <div class="flex justify-end gap-2">
          <Button as-child variant="outline"
            ><Link :href="index().url">Batal</Link></Button
          >
          <Button type="submit" :disabled="form.processing"
            >Tinjau Pengajuan</Button
          >
        </div>
      </form>
      <ConfirmDialog
        v-model:open="reviewing"
        title="Tinjau pengajuan pinjaman"
        :message="`Ajukan ${formatCurrency(form.principal_amount)} untuk ${members.find((m) => String(m.id) === String(form.cooperative_member_id))?.name} selama ${form.term_months} bulan? Jatuh tempo pertama ${formatDate(form.first_due_date)}. ${estimate ? 'Angsuran per bulan ' + formatCurrency(estimate.installment_amount) : ''}`"
        confirm-label="Kirim pengajuan"
        :processing="form.processing"
        @confirm="submit"
      />
    </PageContainer>
  </AppLayout>
</template>
