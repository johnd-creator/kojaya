<script setup lang="ts">
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import {
  Check,
  CheckCircle2,
  ImagePlus,
  PiggyBank,
  ReceiptText,
  Search,
  WalletCards,
  XCircle,
} from "lucide-vue-next";
import { computed, ref, watch } from "vue";
import ConfirmDialog from "@/components/ConfirmDialog.vue";
import WorkspaceHeader from "@/components/dashboard/WorkspaceHeader.vue";
import WorkspaceSummary from "@/components/dashboard/WorkspaceSummary.vue";
import InputError from "@/components/InputError.vue";
import PageContainer from "@/components/PageContainer.vue";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import BulkActionBar from "@/components/ui/data-table/BulkActionBar.vue";
import DataTable from "@/components/ui/data-table/DataTable.vue";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import AppLayout from "@/layouts/AppLayout.vue";
import {
  contributionAmountHelper,
  isFixedContributionCode,
} from "@/lib/contribution-payment";
import {
  formatCurrency,
  formatCurrencyTotal,
  formatDate,
} from "@/lib/formatters";
import {
  isPendingPayment,
  reconcilePaymentSelection,
} from "@/lib/payment-selection";
import {
  approve,
  bulkApprove,
  cancel as cancelPayment,
  proof as paymentProof,
  index,
  store,
} from "@/routes/cooperative/payments";

type MemberOption = {
  id: number;
  member_no: string;
  name: string;
};

type ContributionTypeOption = {
  id: number;
  code: string;
  name: string;
  category: string;
  default_amount: number | string;
};

type PaymentRow = {
  id: number;
  status: string;
  paid_at: string;
  payment_method: string;
  amount: number | string;
  notes?: string | null;
  has_proof?: boolean;
  can_view_proof?: boolean;
  can_cancel?: boolean;
  member?: { name?: string; member_no?: string } | null;
  contribution_type?: { name?: string } | null;
  invoice?: { contribution_type?: { name?: string } | null } | null;
};

const props = defineProps<{
  payments: any;
  members: MemberOption[];
  contributionTypes: ContributionTypeOption[];
  filters: any;
  canApprovePayments: boolean;
}>();

const form = useForm({
  cooperative_member_id: "",
  cooperative_contribution_type_id: "",
  amount: "",
  payment_method: "CASH",
  paid_at: new Date().toISOString().slice(0, 10),
  notes: "",
  proof: null as File | null,
  status: "APPROVED",
});

const memberSearch = ref("");
const memberSearchFocused = ref(false);

const selectedMember = computed(() =>
  props.members.find(
    (member) => String(member.id) === String(form.cooperative_member_id),
  ),
);

const filteredMembers = computed(() => {
  const keyword = memberSearch.value.trim().toLowerCase();
  if (!keyword) return [];
  return props.members
    .filter((member) => {
      const haystack = `${member.name} ${member.member_no}`.toLowerCase();
      return haystack.includes(keyword);
    })
    .slice(0, 8);
});

const showMemberResults = computed(
  () =>
    memberSearchFocused.value &&
    !selectedMember.value &&
    memberSearch.value.trim().length > 0,
);

const selectedContributionType = computed(() =>
  props.contributionTypes.find(
    (type) => String(type.id) === String(form.cooperative_contribution_type_id),
  ),
);

const isFixedContributionType = (type?: ContributionTypeOption): boolean =>
  isFixedContributionCode(type?.code);

const isFixedAmount = computed(() =>
  isFixedContributionType(selectedContributionType.value),
);

const amountHelper = computed(() => {
  return contributionAmountHelper(selectedContributionType.value);
});

const proofFileName = computed(() => form.proof?.name ?? "");

const paymentStatusLabel = (status: string): string => {
  switch (status) {
    case "PENDING":
      return "Menunggu verifikasi";
    case "APPROVED":
      return "Terverifikasi";
    case "REJECTED":
      return "Ditolak";
    case "VOID":
      return "Dibatalkan";
    default:
      return status || "Tidak diketahui";
  }
};

const paymentStatusTableLabel = (status: string): string => {
  switch (status) {
    case "PENDING":
      return "Menunggu";
    case "APPROVED":
      return "Disetujui";
    case "REJECTED":
      return "Ditolak";
    case "VOID":
      return "Dibatalkan";
    default:
      return status || "-";
  }
};

const contributionTypeTableLabel = (name?: string): string =>
  name?.replace(/^Simpanan\s+/i, "") || "-";

const paymentMethodLabel = (method: string): string => {
  switch (method) {
    case "CASH":
      return "Tunai";
    case "TRANSFER":
      return "Transfer";
    case "QRIS":
      return "QRIS";
    default:
      return method || "Tidak diketahui";
  }
};

watch(selectedMember, (member) => {
  if (member) {
    memberSearch.value = `${member.name} (${member.member_no})`;
  }
});

watch(
  selectedContributionType,
  (type, previousType) => {
    if (!type) {
      form.amount = "";
      return;
    }
    const defaultAmount = String(Number(type.default_amount ?? 0));
    if (!isFixedContributionType(type)) {
      if (isFixedContributionType(previousType)) {
        form.amount = "";
      }
      return;
    }
    form.amount = defaultAmount;
  },
  { immediate: true },
);

const selectMember = (member: MemberOption) => {
  form.cooperative_member_id = String(member.id);
  memberSearch.value = `${member.name} (${member.member_no})`;
  memberSearchFocused.value = false;
};

const clearSelectedMember = () => {
  form.cooperative_member_id = "";
  memberSearch.value = "";
  memberSearchFocused.value = false;
};

const closeMemberResults = (event: FocusEvent) => {
  const container = event.currentTarget as HTMLElement;
  if (
    event.relatedTarget instanceof Node &&
    container.contains(event.relatedTarget)
  ) {
    return;
  }
  memberSearchFocused.value = false;
};

const handleProofChange = (event: Event) => {
  const target = event.target as HTMLInputElement;
  form.proof = target.files?.[0] ?? null;
};

const createDialogOpen = ref(false);

const submit = () =>
  form.post(store().url, {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => {
      form.reset(
        "cooperative_member_id",
        "cooperative_contribution_type_id",
        "amount",
        "notes",
        "proof",
      );
      memberSearch.value = "";
      createDialogOpen.value = false;
    },
  });

const approvalCandidate = ref<PaymentRow | null>(null);
const approvingPaymentId = ref<number | null>(null);
const selectedPayments = ref<PaymentRow[]>([]);
const bulkProcessing = ref(false);
const filtersExpanded = ref(false);
const showBulkConfirm = ref(false);
const pendingBulkAction = ref<{
  action: string;
  selected: PaymentRow[];
} | null>(null);

const sortField = ref<string>(props.filters?.sort_field ?? "");
const sortDirection = ref<"asc" | "desc">(
  props.filters?.sort_direction ?? "asc",
);
const filterSearch = ref<string>(props.filters?.search ?? "");
const filterStatus = ref<string>(props.filters?.status ?? "");
const filterPeriod = ref<string>(props.filters?.period ?? "");
const filterPaymentMethod = ref<string>(props.filters?.payment_method ?? "");

const paymentRows = computed<PaymentRow[]>(() =>
  Array.isArray(props.payments) ? props.payments : (props.payments?.data ?? []),
);

const isPaymentSelectable = (payment: PaymentRow): boolean =>
  props.canApprovePayments && isPendingPayment(payment);

const isPaymentSelected = (payment: PaymentRow): boolean =>
  selectedPayments.value.some((selected) => selected.id === payment.id);

const togglePaymentSelection = (payment: PaymentRow): void => {
  if (!isPaymentSelectable(payment)) return;

  if (isPaymentSelected(payment)) {
    selectedPayments.value = selectedPayments.value.filter(
      (selected) => selected.id !== payment.id,
    );

    return;
  }

  selectedPayments.value = [...selectedPayments.value, payment];
};

watch(paymentRows, () => {
  approvalCandidate.value = null;
  showBulkConfirm.value = false;
  pendingBulkAction.value = null;
  selectedPayments.value = reconcilePaymentSelection(
    selectedPayments.value,
    paymentRows.value,
    props.canApprovePayments,
  );
});

const paymentStatusClass = (status: string): string =>
  status === "APPROVED"
    ? "bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300"
    : status === "PENDING"
      ? "bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300"
      : "bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300";

const applyFilters = () => {
  selectedPayments.value = [];
  router.get(
    index().url,
    {
      ...props.filters,
      search: filterSearch.value || null,
      status: filterStatus.value || null,
      period: filterPeriod.value || null,
      payment_method: filterPaymentMethod.value || null,
      page: null,
    },
    { preserveState: true, preserveScroll: true },
  );
};

const resetFilters = () => {
  filterSearch.value = "";
  filterStatus.value = props.canApprovePayments ? "PENDING" : "";
  filterPeriod.value = "";
  filterPaymentMethod.value = "";
  applyFilters();
};

const handleSort = (field: string, dir: "asc" | "desc") => {
  selectedPayments.value = [];
  sortField.value = field;
  sortDirection.value = dir;
  router.get(
    index().url,
    { ...props.filters, sort_field: field, sort_direction: dir },
    { preserveState: true, preserveScroll: true },
  );
};

const handleBulkAction = (action: string, selected: PaymentRow[]) => {
  const eligiblePayments = selected.filter(isPaymentSelectable);
  if (eligiblePayments.length === 0) return;

  pendingBulkAction.value = { action, selected: eligiblePayments };
  showBulkConfirm.value = true;
};

const confirmBulkAction = () => {
  if (
    !pendingBulkAction.value ||
    bulkProcessing.value ||
    approvingPaymentId.value !== null
  )
    return;
  const { action, selected } = pendingBulkAction.value;

  if (action === "approve") {
    const ids = selected.filter(isPaymentSelectable).map((p) => p.id);
    if (!ids.length) return;
    bulkProcessing.value = true;
    router.post(
      bulkApprove().url,
      { ids },
      {
        onFinish: () => {
          bulkProcessing.value = false;
        },
        preserveScroll: true,
        onSuccess: () => {
          selectedPayments.value = [];
          showBulkConfirm.value = false;
          pendingBulkAction.value = null;
        },
        onError: (errors) => {
          showBulkConfirm.value = false;
          pendingBulkAction.value = null;
          paymentActionError.value =
            errors.payment ??
            Object.values(errors)[0] ??
            "Pembayaran belum dapat disetujui.";
        },
      },
    );
  }
};

const approvePayment = () => {
  const payment = approvalCandidate.value;
  if (
    !payment ||
    !isPaymentSelectable(payment) ||
    approvingPaymentId.value !== null ||
    bulkProcessing.value
  )
    return;
  paymentActionError.value = "";
  approvingPaymentId.value = payment.id;

  router.post(
    approve(payment.id).url,
    {},
    {
      preserveScroll: true,
      onSuccess: () => {
        selectedPayments.value = [];
      },
      onFinish: () => {
        approvingPaymentId.value = null;
        approvalCandidate.value = null;
      },
      onError: (errors) => {
        paymentActionError.value =
          errors.payment ??
          errors.approved_by ??
          Object.values(errors)[0] ??
          "Pembayaran belum dapat disetujui.";
      },
    },
  );
};

const paymentActionError = ref("");
const showCancelDialog = ref(false);
const cancellingPayment = ref<PaymentRow | null>(null);
const cancelForm = useForm({ reason: "" });

const openCancelDialog = (payment: PaymentRow) => {
  cancellingPayment.value = payment;
  cancelForm.reset();
  cancelForm.clearErrors();
  showCancelDialog.value = true;
};

const submitCancellation = () => {
  if (!cancellingPayment.value || cancelForm.processing) return;

  cancelForm.post(cancelPayment(cancellingPayment.value.id).url, {
    preserveScroll: true,
    onError: (errors) => {
      cancelForm.setError(
        "reason",
        errors.reason ??
          Object.values(errors)[0] ??
          "Pengajuan belum dapat dibatalkan.",
      );
    },
    onSuccess: () => {
      showCancelDialog.value = false;
      selectedPayments.value = [];
      cancelForm.reset();
    },
  });
};

const columns = computed(() => [
  {
    header: "Tanggal",
    key: "paid_at",
    slot: "paid_at",
    class: "max-w-none! whitespace-nowrap",
    width: "11%",
    sortable: true,
    sortKey: "paid_at",
  },
  {
    header: "Anggota",
    key: "member.name",
    slot: "member",
    class: "max-w-none! min-w-[170px] whitespace-normal",
    width: "16%",
  },
  {
    header: "Jenis Simpanan",
    key: "contribution_type.name",
    slot: "type",
    class: "max-w-none! whitespace-nowrap",
    width: "12%",
  },
  {
    header: "Metode",
    key: "payment_method",
    slot: "method",
    class: "max-w-none! whitespace-nowrap",
    width: "10%",
  },
  {
    header: "Status",
    key: "status",
    slot: "status",
    class: "max-w-none! whitespace-nowrap",
    width: "10%",
    sortable: true,
    sortKey: "status",
  },
  {
    header: "Keterangan",
    key: "notes",
    slot: "notes",
    class: "max-w-none! min-w-[220px] whitespace-normal",
    width: "22%",
  },
  {
    header: "Nominal",
    key: "amount",
    slot: "amount",
    align: "right" as const,
    // Financial values must size the cell; compact table clipping is unsafe here.
    class: "max-w-none! whitespace-nowrap",
    width: "10%",
    sortable: true,
    sortKey: "amount",
  },
  ...[
    {
      header: "Aksi",
      key: "actions",
      slot: "actions",
      class: "max-w-none! min-w-[96px] whitespace-nowrap",
      align: "right" as const,
      width: "9%",
    },
  ],
]);
</script>

<template>
  <Head title="Pembayaran Koperasi" />

  <AppLayout
    :breadcrumbs="[
      { title: 'Koperasi', href: '#' },
      { title: 'Pembayaran', href: index().url },
    ]"
  >
    <PageContainer class="max-w-none gap-4">
      <WorkspaceHeader
        title="Pembayaran Simpanan"
        description="Catat setoran anggota, verifikasi bukti, dan tinjau riwayat pembayaran simpanan."
      >
        <Button size="sm" @click="createDialogOpen = true"
          ><PiggyBank class="size-4" /> Catat Pembayaran</Button
        >
      </WorkspaceHeader>
      <WorkspaceSummary
        :items="[
          {
            label: 'Hasil Filter',
            value: payments.total ?? paymentRows.length,
          },
          { label: 'Ditampilkan', value: paymentRows.length },
          {
            label: 'Menunggu di Halaman Ini',
            value: paymentRows.filter((row) => row.status === 'PENDING').length,
          },
          { label: 'Dipilih', value: selectedPayments.length },
        ]"
      />
      <Dialog v-model:open="createDialogOpen">
        <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-xl">
          <DialogHeader
            ><DialogTitle>Catat Pembayaran</DialogTitle
            ><DialogDescription
              >Cari anggota, pilih jenis simpanan, lalu simpan
              pembayaran.</DialogDescription
            ></DialogHeader
          >
          <form class="space-y-4" @submit.prevent="submit">
            <div class="space-y-2">
              <Label for="member-search">Anggota</Label>
              <div class="relative" @focusout="closeMemberResults">
                <Search
                  class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-zinc-400"
                />
                <Input
                  id="member-search"
                  v-model="memberSearch"
                  class="pl-9"
                  placeholder="Ketik nama atau nomor anggota"
                  autocomplete="off"
                  @focus="memberSearchFocused = true"
                  @input="form.cooperative_member_id = ''"
                />

                <div
                  v-if="showMemberResults"
                  class="absolute left-0 right-0 top-full z-30 mt-2 max-h-72 overflow-y-auto rounded-lg border border-zinc-200/80 bg-white p-1 shadow-lg shadow-zinc-950/10 dark:border-zinc-800/80 dark:bg-zinc-900"
                >
                  <button
                    v-for="member in filteredMembers"
                    :key="member.id"
                    type="button"
                    class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm transition hover:bg-zinc-100 dark:hover:bg-zinc-800"
                    @mousedown.prevent
                    @click="selectMember(member)"
                  >
                    <div>
                      <div class="font-medium text-zinc-950 dark:text-zinc-50">
                        {{ member.name }}
                      </div>
                      <div class="text-xs text-zinc-500">
                        No. Anggota {{ member.member_no }}
                      </div>
                    </div>
                    <Check class="size-4 text-zinc-400" />
                  </button>
                  <div
                    v-if="filteredMembers.length === 0"
                    class="px-3 py-4 text-sm text-zinc-500"
                  >
                    Anggota tidak ditemukan.
                  </div>
                </div>
              </div>
              <InputError :message="form.errors.cooperative_member_id" />

              <div
                v-if="selectedMember"
                class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200/70 bg-zinc-50/90 px-3 py-2 text-sm dark:border-zinc-800/70 dark:bg-zinc-950/70"
              >
                <div>
                  <div class="font-medium text-zinc-950 dark:text-zinc-50">
                    {{ selectedMember.name }}
                  </div>
                  <div class="text-xs text-zinc-500">
                    No. Anggota {{ selectedMember.member_no }}
                  </div>
                </div>
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  @click="clearSelectedMember"
                >
                  Ganti
                </Button>
              </div>
            </div>

            <div class="space-y-2">
              <Label for="cooperative_contribution_type_id"
                >Jenis Simpanan</Label
              >
              <select
                id="cooperative_contribution_type_id"
                v-model="form.cooperative_contribution_type_id"
                required
                class="flex h-10 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm focus:outline-none focus:ring-2 focus:ring-zinc-300 dark:border-zinc-800 dark:bg-zinc-950"
              >
                <option value="">Pilih jenis simpanan</option>
                <option
                  v-for="type in contributionTypes"
                  :key="type.id"
                  :value="String(type.id)"
                >
                  {{ type.name }}
                </option>
              </select>
              <InputError
                :message="form.errors.cooperative_contribution_type_id"
              />
            </div>

            <div
              class="rounded-xl border border-emerald-200/80 bg-emerald-50/80 p-4 text-sm shadow-sm shadow-emerald-950/5 dark:border-emerald-500/20 dark:bg-emerald-500/10"
            >
              <div
                class="flex items-center gap-2 font-medium text-zinc-950 dark:text-zinc-50"
              >
                <WalletCards class="size-4" />
                Aturan Nominal
              </div>
              <p class="mt-2 leading-6 text-zinc-600 dark:text-zinc-300">
                {{ amountHelper }}
              </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
              <div class="space-y-2">
                <Label for="amount">Nominal</Label>
                <Input
                  id="amount"
                  v-model="form.amount"
                  type="number"
                  min="1"
                  :readonly="isFixedAmount"
                  placeholder="Masukkan nominal"
                  required
                />
                <InputError :message="form.errors.amount" />
              </div>

              <div class="space-y-2">
                <Label for="payment_method">Metode Pembayaran</Label>
                <select
                  id="payment_method"
                  v-model="form.payment_method"
                  class="flex h-10 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm focus:outline-none focus:ring-2 focus:ring-zinc-300 dark:border-zinc-800 dark:bg-zinc-950"
                >
                  <option value="CASH">Tunai</option>
                  <option value="TRANSFER">Transfer</option>
                  <option value="QRIS">QRIS</option>
                </select>
                <InputError :message="form.errors.payment_method" />
              </div>
            </div>

            <div class="space-y-2">
              <Label for="paid_at">Tanggal Pembayaran</Label>
              <Input id="paid_at" v-model="form.paid_at" type="date" required />
              <InputError :message="form.errors.paid_at" />
            </div>

            <div class="space-y-2">
              <Label for="notes">Keterangan</Label>
              <Textarea
                id="notes"
                v-model="form.notes"
                :rows="3"
                placeholder="Contoh: setoran simpanan sukarela anggota"
              />
              <InputError :message="form.errors.notes" />
            </div>

            <div class="space-y-2">
              <Label for="proof">Bukti Pembayaran</Label>
              <Input
                id="proof"
                type="file"
                accept="image/png,image/jpeg,image/jpg"
                @change="handleProofChange"
              />
              <div class="flex items-center gap-2 text-xs text-zinc-500">
                <ImagePlus class="size-3.5" />
                Upload gambar bukti transfer atau bukti setor.
              </div>
              <div v-if="proofFileName" class="text-xs text-zinc-500">
                File dipilih: {{ proofFileName }}
              </div>
              <InputError :message="form.errors.proof" />
            </div>

            <Button
              class="w-full shadow-sm"
              type="submit"
              :disabled="form.processing"
            >
              {{ form.processing ? "Menyimpan…" : "Submit Pembayaran" }}
            </Button>
          </form>
        </DialogContent>
      </Dialog>
      <div class="min-w-0">
        <div class="min-w-0">
          <Card
            data-testid="payment-history-card"
            class="min-w-0 gap-0 rounded-xl py-0 overflow-hidden border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 dark:bg-zinc-900/80"
          >
            <div class="flex items-center justify-between border-b px-4 py-3">
              <h2 class="text-sm font-semibold">Riwayat Pembayaran</h2>
              <span class="text-xs text-zinc-500"
                >{{ payments.total ?? paymentRows.length }} pembayaran</span
              >
            </div>
            <CardContent class="px-0 pb-0">
              <p
                v-if="paymentActionError"
                role="alert"
                class="px-4 py-3 text-sm text-red-600 dark:text-red-400"
              >
                {{ paymentActionError }}
              </p>
              <button
                type="button"
                class="mx-4 min-h-11 text-sm font-medium text-emerald-800 sm:hidden dark:text-emerald-300"
                aria-controls="payment-filters"
                :aria-expanded="filtersExpanded"
                @click="filtersExpanded = !filtersExpanded"
              >
                {{ filtersExpanded ? "Tutup filter" : "Cari dan filter" }} ·
                {{ filterStatus ? paymentStatusLabel(filterStatus) : "Semua" }}
              </button>
              <form
                id="payment-filters"
                :class="filtersExpanded ? 'grid' : 'hidden sm:grid'"
                class="min-w-0 gap-3 border-b border-zinc-200/70 p-4 sm:grid-cols-2 xl:grid-cols-[minmax(11rem,1.5fr)_minmax(9rem,1fr)_minmax(9rem,1fr)_minmax(9rem,1fr)_auto] dark:border-zinc-800/70"
                @submit.prevent="applyFilters"
              >
                <div class="space-y-1.5 sm:col-span-2 xl:col-span-1">
                  <Label for="payment-filter-search">Cari pembayaran</Label>
                  <Input
                    id="payment-filter-search"
                    v-model="filterSearch"
                    placeholder="Cari nama/no. anggota"
                  />
                </div>
                <div class="space-y-1.5">
                  <Label for="payment-filter-status">Status</Label>
                  <select
                    id="payment-filter-status"
                    v-model="filterStatus"
                    class="flex h-10 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm focus:outline-none focus:ring-2 focus:ring-zinc-300 dark:border-zinc-800 dark:bg-zinc-950"
                  >
                    <option value="">Semua status</option>
                    <option value="PENDING">Menunggu verifikasi</option>
                    <option value="APPROVED">Terverifikasi</option>
                    <option value="REJECTED">Ditolak</option>
                    <option value="VOID">Dibatalkan</option>
                  </select>
                </div>
                <div class="space-y-1.5">
                  <Label for="payment-filter-period">Periode pembayaran</Label>
                  <Input
                    id="payment-filter-period"
                    v-model="filterPeriod"
                    type="month"
                  />
                </div>
                <div class="space-y-1.5">
                  <Label for="payment-filter-method">Metode pembayaran</Label>
                  <select
                    id="payment-filter-method"
                    v-model="filterPaymentMethod"
                    class="flex h-10 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm focus:outline-none focus:ring-2 focus:ring-zinc-300 dark:border-zinc-800 dark:bg-zinc-950"
                  >
                    <option value="">Semua metode</option>
                    <option value="CASH">Tunai</option>
                    <option value="TRANSFER">Transfer</option>
                    <option value="QRIS">QRIS</option>
                  </select>
                </div>
                <div class="flex items-end gap-2 sm:col-span-2 xl:col-span-1">
                  <Button type="submit">Terapkan filter</Button>
                  <Button type="button" variant="outline" @click="resetFilters">
                    Atur ulang
                  </Button>
                </div>
              </form>
              <BulkActionBar
                :selected="selectedPayments"
                :actions="
                  canApprovePayments
                    ? [
                        {
                          label: `Setujui ${selectedPayments.length} terpilih`,
                          action: 'approve',
                          variant: 'default' as const,
                        },
                      ]
                    : []
                "
                @action="handleBulkAction"
                @clear="selectedPayments = []"
              />
              <DataTable
                class="hidden sm:block"
                :columns="columns"
                :data="payments"
                table-class="min-w-[1050px] table-auto [&_tbody_tr]:opacity-100"
                compact
                :searchable="false"
                :empty-icon="ReceiptText"
                empty-message="Belum ada pembayaran yang tercatat."
                :selectable="canApprovePayments"
                :selected="selectedPayments"
                :sort-field="sortField"
                :sort-direction="sortDirection"
                :is-row-selectable="isPaymentSelectable"
                @selection-change="selectedPayments = $event"
                @page-change="selectedPayments = []"
                @sort="handleSort"
              >
                <template #paid_at="{ row }">
                  <span class="tabular-nums">{{
                    formatDate(row.paid_at)
                  }}</span>
                </template>

                <template #member="{ row }">
                  <div
                    class="whitespace-normal break-words font-semibold text-zinc-950 dark:text-white"
                  >
                    {{ row.member?.name || "-" }}
                  </div>
                  <div class="text-xs text-zinc-500">
                    {{ row.member?.member_no || "-" }}
                  </div>
                </template>

                <template #type="{ row }">
                  <Badge
                    variant="outline"
                    class="inline-flex max-w-full truncate overflow-hidden whitespace-nowrap bg-indigo-100 px-2 py-0.5 text-xs text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300"
                  >
                    {{
                      contributionTypeTableLabel(
                        row.contribution_type?.name ||
                          row.invoice?.contribution_type?.name,
                      )
                    }}
                  </Badge>
                </template>

                <template #method="{ row }">
                  <Badge
                    data-testid="payment-method"
                    variant="outline"
                    class="inline-flex max-w-full truncate overflow-hidden whitespace-nowrap bg-zinc-100 px-2 py-0.5 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"
                  >
                    {{ paymentMethodLabel(row.payment_method) }}
                  </Badge>
                </template>

                <template #status="{ row }">
                  <Badge
                    data-testid="payment-status"
                    variant="outline"
                    :class="
                      row.status === 'APPROVED'
                        ? 'inline-flex max-w-full truncate overflow-hidden whitespace-nowrap bg-emerald-100 px-2 py-0.5 text-xs text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'
                        : row.status === 'PENDING'
                          ? 'inline-flex max-w-full truncate overflow-hidden whitespace-nowrap bg-amber-100 px-2 py-0.5 text-xs text-amber-700 dark:bg-amber-500/20 dark:text-amber-300'
                          : 'inline-flex max-w-full truncate overflow-hidden whitespace-nowrap bg-zinc-100 px-2 py-0.5 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300'
                    "
                  >
                    {{ paymentStatusTableLabel(row.status) }}
                  </Badge>
                </template>

                <template #notes="{ value }">
                  <span
                    class="block whitespace-normal break-words text-xs text-zinc-600 dark:text-zinc-400"
                    :title="value || ''"
                  >
                    {{ value || "-" }}
                  </span>
                </template>

                <template #amount="{ value }">
                  <span
                    data-testid="payment-amount"
                    class="text-xs font-semibold [overflow-wrap:anywhere] tabular-nums text-emerald-700 dark:text-emerald-300"
                  >
                    {{ formatCurrency(value) }}
                  </span>
                </template>

                <template #actions="{ row }">
                  <Button
                    v-if="row.has_proof && row.can_view_proof"
                    class="h-auto min-h-8 max-w-full break-words whitespace-normal px-2 py-1 text-center text-xs leading-tight"
                    as-child
                    variant="outline"
                    size="sm"
                  >
                    <a
                      :href="paymentProof.url(row.id)"
                      target="_blank"
                      rel="noopener noreferrer"
                      >Lihat Bukti Transfer</a
                    >
                  </Button>
                  <Button
                    v-if="canApprovePayments && row.status === 'PENDING'"
                    size="icon"
                    class="size-8"
                    :aria-label="
                      approvingPaymentId === row.id
                        ? 'Memproses pembayaran'
                        : 'Setujui pembayaran'
                    "
                    :title="
                      approvingPaymentId === row.id
                        ? 'Memproses pembayaran'
                        : 'Setujui pembayaran'
                    "
                    :disabled="approvingPaymentId === row.id"
                    @click="approvalCandidate = row"
                  >
                    <CheckCircle2 class="size-4" />
                  </Button>
                  <span
                    v-if="
                      !row.has_proof &&
                      !(canApprovePayments && row.status === 'PENDING')
                    "
                    class="text-xs text-zinc-400"
                    >-</span
                  >
                  <Button
                    v-if="row.can_cancel && row.status === 'PENDING'"
                    variant="destructive"
                    size="icon"
                    class="size-8"
                    aria-label="Batalkan pengajuan"
                    title="Batalkan pengajuan"
                    :disabled="
                      approvingPaymentId === row.id || cancelForm.processing
                    "
                    @click="openCancelDialog(row)"
                  >
                    <XCircle class="size-4" />
                  </Button>
                </template>
              </DataTable>

              <div
                class="space-y-3 p-4 sm:hidden"
                aria-label="Daftar pembayaran dalam tampilan kartu"
              >
                <p
                  v-if="paymentRows.length === 0"
                  class="py-8 text-center text-sm text-zinc-500"
                >
                  Belum ada pembayaran yang tercatat.
                </p>

                <article
                  v-for="payment in paymentRows"
                  :key="payment.id"
                  data-testid="payment-card"
                  class="rounded-xl border border-zinc-200/80 bg-white p-4 shadow-sm dark:border-zinc-800/80 dark:bg-zinc-950/40"
                >
                  <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                      <p
                        class="whitespace-normal break-words font-semibold text-zinc-950 dark:text-white"
                      >
                        {{ payment.member?.name || "Anggota tidak diketahui" }}
                      </p>
                      <p class="mt-0.5 text-xs text-zinc-500">
                        {{ payment.member?.member_no || "-" }}
                      </p>
                    </div>
                    <input
                      v-if="isPaymentSelectable(payment)"
                      type="checkbox"
                      :aria-label="`Pilih pembayaran ${payment.member?.name || payment.id}`"
                      class="mt-1 size-4 shrink-0 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-500 dark:border-zinc-600"
                      :checked="isPaymentSelected(payment)"
                      @change="togglePaymentSelection(payment)"
                    />
                  </div>

                  <div
                    class="mt-4 flex flex-wrap items-end justify-between gap-3"
                  >
                    <div>
                      <p
                        class="text-xs font-medium uppercase tracking-wide text-zinc-500"
                      >
                        Nominal
                      </p>
                      <p
                        data-testid="payment-amount"
                        class="mt-1 text-lg font-bold [overflow-wrap:anywhere] tabular-nums text-emerald-700 dark:text-emerald-300"
                      >
                        {{ formatCurrency(payment.amount) }}
                      </p>
                    </div>
                    <Badge
                      variant="outline"
                      :class="paymentStatusClass(payment.status)"
                    >
                      {{ paymentStatusLabel(payment.status) }}
                    </Badge>
                  </div>

                  <dl
                    class="mt-4 grid grid-cols-2 gap-3 border-t border-zinc-200/70 pt-3 text-sm dark:border-zinc-800/70"
                  >
                    <div>
                      <dt class="text-xs text-zinc-500">Tanggal</dt>
                      <dd
                        class="mt-1 font-medium text-zinc-800 dark:text-zinc-200"
                      >
                        {{ formatDate(payment.paid_at) }}
                      </dd>
                    </div>
                    <div>
                      <dt class="text-xs text-zinc-500">Metode</dt>
                      <dd
                        class="mt-1 font-medium text-zinc-800 dark:text-zinc-200"
                      >
                        {{ paymentMethodLabel(payment.payment_method) }}
                      </dd>
                    </div>
                    <div class="col-span-2">
                      <dt class="text-xs text-zinc-500">Jenis simpanan</dt>
                      <dd
                        class="mt-1 font-medium text-zinc-800 dark:text-zinc-200"
                      >
                        {{
                          payment.contribution_type?.name ||
                          payment.invoice?.contribution_type?.name ||
                          "-"
                        }}
                      </dd>
                    </div>
                    <div v-if="payment.notes" class="col-span-2 min-w-0">
                      <dt class="text-xs text-zinc-500">Keterangan</dt>
                      <dd
                        class="mt-1 truncate font-medium text-zinc-800 dark:text-zinc-200"
                        :title="payment.notes"
                      >
                        {{ payment.notes }}
                      </dd>
                    </div>
                  </dl>

                  <Button
                    v-if="payment.has_proof && payment.can_view_proof"
                    as-child
                    variant="outline"
                    class="mt-4 w-full"
                  >
                    <a
                      :href="paymentProof.url(payment.id)"
                      target="_blank"
                      rel="noopener noreferrer"
                      >Lihat Bukti Transfer</a
                    >
                  </Button>
                  <div
                    v-if="canApprovePayments && payment.status === 'PENDING'"
                    class="mt-4 border-t border-zinc-200/70 pt-3 dark:border-zinc-800/70"
                  >
                    <Button
                      class="w-full"
                      size="sm"
                      :disabled="approvingPaymentId === payment.id"
                      @click="approvalCandidate = payment"
                    >
                      <CheckCircle2 class="size-4" />
                      {{
                        approvingPaymentId === payment.id
                          ? "Memproses"
                          : "Setujui pembayaran"
                      }}
                    </Button>
                  </div>
                  <Button
                    v-if="payment.can_cancel && payment.status === 'PENDING'"
                    variant="destructive"
                    size="sm"
                    class="mt-3 w-full"
                    :disabled="
                      approvingPaymentId === payment.id || cancelForm.processing
                    "
                    @click="openCancelDialog(payment)"
                  >
                    <XCircle class="size-4" />
                    Batalkan pengajuan
                  </Button>
                </article>
              </div>
              <nav
                v-if="payments.last_page > 1"
                aria-label="Halaman pembayaran"
                class="flex flex-wrap items-center justify-center gap-2 border-t border-zinc-200 p-4 dark:border-zinc-800 sm:hidden"
              >
                <Button
                  v-for="(link, linkIndex) in payments.links"
                  :key="linkIndex"
                  as-child
                  size="sm"
                  :variant="link.active ? 'default' : 'outline'"
                  :disabled="!link.url"
                >
                  <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    :aria-current="link.active ? 'page' : undefined"
                    @click="selectedPayments = []"
                    >{{
                      link.label.includes("Previous")
                        ? "Sebelumnya"
                        : link.label.includes("Next")
                          ? "Berikutnya"
                          : link.label
                    }}</Link
                  >
                  <span v-else aria-disabled="true">{{
                    link.label.includes("Previous")
                      ? "Sebelumnya"
                      : link.label.includes("Next")
                        ? "Berikutnya"
                        : link.label
                  }}</span>
                </Button>
              </nav>
            </CardContent>
          </Card>
        </div>
      </div>
    </PageContainer>

    <Dialog v-model:open="showCancelDialog">
      <DialogContent class="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Batalkan pengajuan pembayaran</DialogTitle>
          <DialogDescription>
            Pengajuan {{ cancellingPayment?.member?.name }} sebesar
            {{ formatCurrency(cancellingPayment?.amount ?? 0) }} akan
            dibatalkan. Bukti dan riwayat tetap tersimpan. Saldo dan tagihan
            tidak berubah.
          </DialogDescription>
        </DialogHeader>
        <form class="space-y-4" @submit.prevent="submitCancellation">
          <div class="space-y-2">
            <Label for="payment-cancellation-reason">Alasan pembatalan</Label>
            <Textarea
              id="payment-cancellation-reason"
              v-model="cancelForm.reason"
              required
              maxlength="1000"
              placeholder="Contoh: pengajuan ganda untuk transfer yang sama"
              :disabled="cancelForm.processing"
            />
            <InputError :message="cancelForm.errors.reason" />
          </div>
          <DialogFooter class="gap-2">
            <Button
              type="button"
              variant="outline"
              :disabled="cancelForm.processing"
              @click="showCancelDialog = false"
              >Kembali</Button
            >
            <Button
              type="submit"
              variant="destructive"
              :disabled="cancelForm.processing || !cancelForm.reason.trim()"
            >
              {{ cancelForm.processing ? "Memproses" : "Batalkan pengajuan" }}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>

    <ConfirmDialog
      v-if="approvalCandidate"
      :open="true"
      @update:open="
        (open) => {
          if (!open && approvingPaymentId === null) approvalCandidate = null;
        }
      "
      title="Setujui pembayaran?"
      :message="`Verifikasi pembayaran ${formatCurrency(approvalCandidate.amount)} untuk ${approvalCandidate.member?.name || 'anggota'} (${approvalCandidate.member?.member_no || approvalCandidate.id}). Pastikan bukti sudah sesuai.`"
      :processing="approvingPaymentId !== null"
      confirm-label="Setujui pembayaran"
      @confirm="approvePayment"
    />
    <ConfirmDialog
      v-if="pendingBulkAction"
      v-model:open="showBulkConfirm"
      title="Konfirmasi persetujuan pembayaran"
      :processing="bulkProcessing"
      :confirm-label="
        bulkProcessing
          ? 'Memproses…'
          : `Setujui ${pendingBulkAction.selected.length} pembayaran`
      "
      :message="`${pendingBulkAction.selected.length} pembayaran terpilih dengan total ${formatCurrencyTotal(pendingBulkAction.selected.map((row) => row.amount))} akan disetujui.`"
      @confirm="confirmBulkAction"
    >
      <details>
        <summary class="cursor-pointer text-sm font-semibold">
          Rincian pembayaran
        </summary>
        <ul class="mt-2 max-h-48 divide-y overflow-y-auto text-sm">
          <li
            v-for="row in pendingBulkAction.selected"
            :key="row.id"
            class="flex flex-wrap justify-between gap-2 py-2"
          >
            <span
              >{{ row.member?.name }} ·
              {{ row.member?.member_no || row.id }}</span
            ><strong class="tabular-nums">{{
              formatCurrency(row.amount)
            }}</strong>
          </li>
        </ul>
      </details>
    </ConfirmDialog>
  </AppLayout>
</template>
