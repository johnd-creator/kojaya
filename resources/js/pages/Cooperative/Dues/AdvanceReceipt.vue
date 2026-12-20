<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import PageContainer from "@/components/PageContainer.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import AppLayout from "@/layouts/AppLayout.vue";
import { formatCurrency } from "@/lib/formatters";
import { cancel, index, proof } from "@/routes/cooperative/dues/advance";
defineProps<{
  group: {
    id: number;
    status: string;
    paid_at: string;
    amount: string;
    start_period: string;
    months: number;
    payment_method: string;
    reference_no: string | null;
    cancellation_reason: string | null;
    member: { name: string; member_no: string };
    organization?: { name: string; code: string };
    contribution_type?: { name: string };
    allocations: { period: string; remaining_cents: number }[];
    payments: { id: number; receipt_no: string; status: string }[];
  };
  canCancel: boolean;
  hasProof: boolean;
}>();
const form = useForm({ reason: "" });
const printReceipt = () => window.print();
</script>
<template>
  <AppLayout
    ><Head :title="`Bukti pembayaran AP-${group.id}`" /><PageContainer
      class="space-y-5"
    >
      <div class="flex flex-wrap gap-3 print:hidden">
        <Link :href="index.url()" class="underline"
          >Kembali ke pembayaran beberapa bulan</Link
        ><Button variant="outline" @click="printReceipt">Cetak bukti</Button>
      </div>
      <article id="advance-receipt" class="space-y-4 rounded-lg border p-5">
        <h1 class="text-2xl font-semibold">
          Bukti kelompok pembayaran AP-{{ group.id }}
        </h1>
        <p>
          {{ group.organization?.name ?? "Koperasi" }} ·
          {{ group.contribution_type?.name ?? "Iuran bulanan" }}
        </p>
        <a
          v-if="hasProof"
          :href="proof.url(group.id)"
          class="underline print:hidden"
          >Unduh bukti transfer</a
        >
        <p class="font-semibold">
          {{
            group.status === "VOID"
              ? "DIBATALKAN — bukan bukti pembayaran aktif"
              : "Pembayaran disetujui"
          }}
        </p>
        <p>{{ group.member.member_no }} · {{ group.member.name }}</p>
        <p>
          Tanggal penerimaan: {{ group.paid_at.slice(0, 10) }} ·
          {{ group.payment_method }}
        </p>
        <p>Referensi: {{ group.reference_no || "—" }}</p>
        <ul class="divide-y">
          <li
            v-for="row in group.allocations"
            :key="row.period"
            class="flex justify-between gap-3 py-2"
          >
            <span
              >{{ row.period
              }}{{
                row.remaining_cents === 0 ? " (sudah lunas sebelumnya)" : ""
              }}</span
            ><span>{{ formatCurrency(row.remaining_cents / 100) }}</span>
          </li>
        </ul>
        <p class="text-xl font-semibold">
          Total penerimaan {{ formatCurrency(Number(group.amount)) }}
        </p>
        <p class="text-sm text-muted-foreground">
          Rincian di atas adalah alokasi dari total yang sama, bukan tambahan
          penerimaan. Bukti ini tidak menyatakan bahwa tunggakan di luar rentang
          sudah lunas.
        </p>
        <p v-if="group.cancellation_reason">
          Alasan pembatalan: {{ group.cancellation_reason }}
        </p>
        <details>
          <summary>Referensi bukti per alokasi</summary>
          <ul>
            <li v-for="payment in group.payments" :key="payment.id">
              {{ payment.receipt_no || `Pembayaran ${payment.id}` }} ·
              {{ payment.status }}
            </li>
          </ul>
        </details>
      </article>
      <form
        v-if="canCancel && group.status !== 'VOID'"
        class="space-y-3 rounded-lg border p-4 print:hidden"
        @submit.prevent="form.post(cancel.url(group.id))"
      >
        <h2 class="font-semibold">Batalkan seluruh kelompok</h2>
        <p class="text-sm">
          Seluruh alokasi dibatalkan bersama. Refund uang fisik/bank memerlukan
          proses terpisah.
        </p>
        <Label for="advance-reason">Alasan pembatalan</Label
        ><Input
          id="advance-reason"
          v-model="form.reason"
          required
          maxlength="1000"
        />
        <p v-if="form.errors.reason" role="alert" class="text-destructive">
          {{ form.errors.reason }}
        </p>
        <Button variant="destructive" :disabled="form.processing"
          >Konfirmasi pembatalan seluruh alokasi</Button
        >
      </form>
    </PageContainer></AppLayout
  >
</template>

<style>
@media print {
  body:has(#advance-receipt) * {
    visibility: hidden;
  }
  body:has(#advance-receipt) #advance-receipt,
  body:has(#advance-receipt) #advance-receipt * {
    visibility: visible;
  }
  body:has(#advance-receipt) #advance-receipt {
    position: absolute;
    inset: 0;
    width: 100%;
    border: 0;
    color: black;
    background: white;
  }
}
</style>
