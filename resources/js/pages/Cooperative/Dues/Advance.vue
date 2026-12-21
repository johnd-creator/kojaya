<script setup lang="ts">
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import { ref, watch } from "vue";
import PageContainer from "@/components/PageContainer.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import AppLayout from "@/layouts/AppLayout.vue";
import { formatCurrency } from "@/lib/formatters";
import { index, preview, store, show } from "@/routes/cooperative/dues/advance";

type Row = {
  period: string;
  status: string;
  remaining_cents: number;
  amount_cents: number;
  paid_cents: number;
};
type Preview = {
  rows: Row[];
  total_cents: number;
  snapshot: string;
  outside_open_invoices: number;
};
const props = defineProps<{
  members: { id: number; name: string; member_no: string }[];
  types: { id: number; name: string }[];
  groups: {
    data: {
      id: number;
      amount: string;
      start_period: string;
      months: number;
      status: string;
      member: { name: string };
    }[];
    links: { url: string | null; label: string; active: boolean }[];
  };
  search: string;
  defaults?: { paid_at: string; start_period: string };
}>();
const form = useForm({
  cooperative_member_id: "",
  cooperative_contribution_type_id: "",
  start_period:
    props.defaults?.start_period ?? new Date().toISOString().slice(0, 7),
  months: 6,
  paid_at: props.defaults?.paid_at ?? new Date().toISOString().slice(0, 10),
  payment_method: "CASH",
  reference_no: "",
  notes: "",
  amount: "",
  snapshot: "",
  proof: null as File | null,
  idempotency_key: crypto.randomUUID(),
});
const plan = ref<Preview | null>(null);
const loading = ref(false);
const error = ref("");
const searchText = ref(props.search);
watch(
  () => [
    form.cooperative_member_id,
    form.cooperative_contribution_type_id,
    form.start_period,
    form.months,
  ],
  () => {
    plan.value = null;
    form.snapshot = "";
  },
);
async function loadPreview() {
  form.clearErrors();
  loading.value = true;
  error.value = "";
  plan.value = null;
  const selection = () =>
    JSON.stringify({
      cooperative_member_id: form.cooperative_member_id,
      cooperative_contribution_type_id: form.cooperative_contribution_type_id,
      start_period: form.start_period,
      months: form.months,
    });
  const requestedSelection = selection();
  try {
    const token = document.cookie
      .split("; ")
      .find((value) => value.startsWith("XSRF-TOKEN="))
      ?.split("=")
      .slice(1)
      .join("=");
    const response = await fetch(preview.url(), {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": decodeURIComponent(token ?? ""),
      },
      body: requestedSelection,
    });
    const result = await response.json();
    if (selection() !== requestedSelection)
      throw new Error("Pilihan berubah. Muat preview kembali.");
    if (!response.ok)
      throw new Error(
        Object.values(result.errors ?? {})
          .flat()
          .join(" ") || "Preview tidak dapat dimuat.",
      );
    plan.value = result as Preview;
    form.snapshot = result.snapshot;
    form.amount = (result.total_cents / 100).toFixed(2);
    form.idempotency_key = crypto.randomUUID();
  } catch (exception) {
    error.value =
      exception instanceof Error
        ? exception.message
        : "Periksa koneksi dan coba kembali.";
  } finally {
    loading.value = false;
  }
}
function submit() {
  form.post(store.url(), { forceFormData: true });
}
</script>

<template>
  <AppLayout>
    <Head title="Bayar beberapa bulan" />
    <PageContainer class="space-y-6">
      <div>
        <h1 class="text-2xl font-semibold">Bayar beberapa bulan</h1>
        <p class="text-sm text-muted-foreground">
          Satu penerimaan, alokasi per bulan. Periksa rincian sebelum mencatat
          pembayaran.
        </p>
      </div>
      <form
        class="flex flex-wrap items-end gap-3"
        @submit.prevent="
          router.get(index.url(), { q: searchText }, { preserveState: true })
        "
      >
        <div>
          <Label for="member-search">Cari anggota (maksimal 25 hasil)</Label
          ><Input
            id="member-search"
            v-model="searchText"
            placeholder="Nama atau nomor anggota"
          />
        </div>
        <Button variant="outline">Cari</Button>
      </form>
      <form
        class="space-y-5 rounded-lg border p-4"
        @submit.prevent="loadPreview"
      >
        <div class="grid gap-4 sm:grid-cols-2">
          <div class="space-y-2">
            <Label for="advance-member">Anggota</Label
            ><select
              id="advance-member"
              v-model="form.cooperative_member_id"
              required
              class="h-10 w-full rounded-md border bg-background px-3"
            >
              <option value="">Pilih anggota</option>
              <option
                v-for="member in members"
                :key="member.id"
                :value="member.id"
              >
                {{ member.member_no }} — {{ member.name }}
              </option>
            </select>
          </div>
          <div class="space-y-2">
            <Label for="advance-type">Jenis iuran</Label
            ><select
              id="advance-type"
              v-model="form.cooperative_contribution_type_id"
              required
              class="h-10 w-full rounded-md border bg-background px-3"
            >
              <option value="">Pilih jenis</option>
              <option v-for="type in types" :key="type.id" :value="type.id">
                {{ type.name }}
              </option>
            </select>
          </div>
          <div class="space-y-2">
            <Label for="advance-start">Bulan awal</Label
            ><Input
              id="advance-start"
              v-model="form.start_period"
              type="month"
              required
            />
          </div>
          <div class="space-y-2">
            <Label for="advance-months">Jumlah bulan (1–12)</Label
            ><Input
              id="advance-months"
              v-model="form.months"
              type="number"
              min="1"
              max="12"
              required
            />
          </div>
        </div>
        <Button :disabled="loading || form.processing">{{
          loading ? "Memuat…" : "Preview alokasi"
        }}</Button>
        <p v-if="error" role="alert" class="text-sm text-destructive">
          {{ error }}
        </p>
        <p v-if="!members.length" class="text-sm text-muted-foreground">
          Tidak ada anggota aktif yang cocok dengan pencarian.
        </p>
      </form>
      <form
        v-if="plan"
        class="space-y-4 rounded-lg border p-4"
        @submit.prevent="submit"
      >
        <h2 class="text-lg font-semibold">Konfirmasi penerimaan</h2>
        <p v-if="plan.outside_open_invoices" class="text-sm text-amber-700">
          Ada {{ plan.outside_open_invoices }} tagihan belum lunas di luar
          rentang. Pembayaran ini tidak melunasinya.
        </p>
        <ul class="divide-y">
          <li
            v-for="row in plan.rows"
            :key="row.period"
            class="flex flex-wrap justify-between gap-2 py-3"
          >
            <span
              >{{ row.period }} —
              {{
                row.remaining_cents === 0
                  ? "Sudah lunas, dilewati"
                  : "Akan dilunasi"
              }}</span
            ><strong>{{ formatCurrency(row.remaining_cents / 100) }}</strong>
          </li>
        </ul>
        <p class="text-lg font-semibold">
          Total diterima: {{ formatCurrency(plan.total_cents / 100) }}
        </p>
        <p class="text-sm text-muted-foreground">
          Tanggal penerimaan berbeda dari periode iuran. Tidak ada saldo sisa
          yang ditampung; jumlah uang harus tepat sesuai total.
        </p>
        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <Label for="advance-paid">Tanggal uang diterima</Label
            ><Input
              id="advance-paid"
              v-model="form.paid_at"
              type="date"
              required
            />
          </div>
          <div>
            <Label for="advance-method">Metode</Label
            ><select
              id="advance-method"
              v-model="form.payment_method"
              class="h-10 w-full rounded-md border bg-background px-3"
            >
              <option value="CASH">Tunai</option>
              <option value="TRANSFER">Transfer manual</option>
            </select>
          </div>
          <div>
            <Label for="advance-reference">Referensi transfer / kas</Label
            ><Input
              id="advance-reference"
              v-model="form.reference_no"
              maxlength="255"
            />
          </div>
          <div>
            <Label for="advance-notes">Catatan</Label
            ><Input id="advance-notes" v-model="form.notes" maxlength="1000" />
          </div>
        </div>
        <div class="space-y-2">
          <Label for="advance-proof"
            >Bukti transfer (opsional, JPG/PNG/PDF, maksimal 4 MB)</Label
          ><Input
            id="advance-proof"
            type="file"
            accept="image/jpeg,image/png,application/pdf"
            @change="
              form.proof =
                ($event.target as HTMLInputElement).files?.[0] ?? null
            "
          />
        </div>
        <ul
          v-if="Object.keys(form.errors).length"
          role="alert"
          class="text-sm text-destructive"
        >
          <li v-for="(message, field) in form.errors" :key="field">
            {{ message }}
          </li>
        </ul>
        <Button :disabled="form.processing || plan.total_cents <= 0">{{
          form.processing
            ? "Mencatat…"
            : "Konfirmasi uang diterima dan lunasi periode"
        }}</Button>
      </form>
      <section class="space-y-3">
        <h2 class="text-lg font-semibold">Riwayat kelompok pembayaran</h2>
        <p v-if="!groups.data.length" class="text-muted-foreground">
          Belum ada pembayaran beberapa bulan.
        </p>
        <ul class="divide-y">
          <li v-for="group in groups.data" :key="group.id" class="py-3">
            <Link :href="show.url(group.id)" class="underline"
              >{{ group.member.name }} · {{ group.start_period }} ·
              {{ group.months }} bulan</Link
            >
            <p>
              {{ formatCurrency(Number(group.amount)) }} · {{ group.status }}
            </p>
          </li>
        </ul>
        <nav aria-label="Halaman riwayat" class="flex flex-wrap gap-2">
          <template v-for="(link, i) in groups.links" :key="i"
            ><Link
              v-if="link.url"
              :href="link.url"
              class="rounded border px-3 py-2"
              :aria-current="link.active ? 'page' : undefined"
              ><span v-html="link.label" /></Link
          ></template>
        </nav>
      </section>
    </PageContainer>
  </AppLayout>
</template>
