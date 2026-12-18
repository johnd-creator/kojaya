<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import {
  ImageOff,
  Plus,
  Search,
  ShoppingCart,
  Store,
  Trash2,
} from "lucide-vue-next";
import { computed, ref, onMounted, onUnmounted } from "vue";
import WorkspaceHeader from "@/components/dashboard/WorkspaceHeader.vue";
import InfoTooltip from "@/components/InfoTooltip.vue";
import InputError from "@/components/InputError.vue";
import PageContainer from "@/components/PageContainer.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/AppLayout.vue";
import { formatCurrency } from "@/lib/formatters";
import { index } from "@/routes/cooperative/pos";
import { index as transactionIndex } from "@/routes/cooperative/pos/transactions";
import { store as storeTransaction } from "@/routes/cooperative/pos/transactions";

type Product = {
  id: number;
  name: string;
  sku: string;
  barcode: string | null;
  sale_price: number | string;
  stock: number;
  image_url: string | null;
  pos_category_id: number | null;
};

type CartItem = Product & { quantity: number };

const props = defineProps<{
  products: Product[];
  categories: any[];
  members: any[];
}>();

const cartVisible = ref(false);
let cartObserver: IntersectionObserver | undefined;
const fullscreenAvailable = ref(false);
const fullscreen = ref(false);
const fullscreenError = ref(false);
function syncFullscreen() {
  fullscreen.value = Boolean(document.fullscreenElement);
}
async function toggleFullscreen() {
  fullscreenError.value = false;
  try {
    if (document.fullscreenElement) await document.exitFullscreen();
    else await document.documentElement.requestFullscreen();
  } catch {
    fullscreenError.value = true;
  }
}
function focusRegister(id: string) {
  document.getElementById(id)?.focus();
}
function handleShortcut(event: KeyboardEvent) {
  if (
    event.ctrlKey ||
    event.altKey ||
    event.metaKey ||
    event.shiftKey ||
    event.defaultPrevented ||
    document.querySelector('[role="dialog"]')
  )
    return;
  const target = (
    {
      F2: "pos-search",
      F4: "pos-member",
      F8: paymentMethod.value === "CASH" ? "pos-cash" : "pos-method",
    } as Record<string, string>
  )[event.key];
  if (!target) return;
  event.preventDefault();
  focusRegister(target);
}
onMounted(() => {
  const panel = document.getElementById("pos-cart");
  if (panel) {
    cartObserver = new IntersectionObserver(
      ([entry]) => {
        cartVisible.value = entry.isIntersecting;
      },
      { rootMargin: "0px 0px -80px 0px" },
    );
    cartObserver.observe(panel);
  }
  fullscreenAvailable.value = document.fullscreenEnabled;
  document.addEventListener("fullscreenchange", syncFullscreen);
  syncFullscreen();
  window.addEventListener("keydown", handleShortcut);
  if (window.matchMedia("(pointer:fine)").matches) focusRegister("pos-search");
});
onUnmounted(() => {
  cartObserver?.disconnect();
  window.removeEventListener("keydown", handleShortcut);
  document.removeEventListener("fullscreenchange", syncFullscreen);
  if (document.fullscreenElement === document.documentElement) {
    void document.exitFullscreen().catch(() => {
      // The browser may already be leaving fullscreen during navigation.
    });
  }
});
const search = ref("");
const selectedCategory = ref("");
const cart = ref<CartItem[]>([]);
const paymentMethod = ref("CASH");
const memberId = ref("");
const discountAmount = ref(0);
const cashReceived = ref(0);
const storeDelegateCode = ref("");
const purchaserName = ref("");
const purchaseNote = ref("");
const stockError = ref<string | null>(null);

const products = computed(() =>
  props.products.filter((product) => {
    const matchesSearch =
      !search.value ||
      product.name.toLowerCase().includes(search.value.toLowerCase()) ||
      product.sku.toLowerCase().includes(search.value.toLowerCase()) ||
      (product.barcode ?? "").includes(search.value);
    const matchesCategory =
      !selectedCategory.value ||
      String(product.pos_category_id ?? "") === selectedCategory.value;
    return matchesSearch && matchesCategory;
  }),
);

const subtotal = computed(() =>
  cart.value.reduce(
    (sum, item) => sum + Number(item.sale_price) * item.quantity,
    0,
  ),
);

const discountSafe = computed(() =>
  Math.max(0, Math.min(Number(discountAmount.value) || 0, subtotal.value)),
);

const total = computed(() => Math.max(subtotal.value - discountSafe.value, 0));

const cashChange = computed(() => {
  if (paymentMethod.value !== "CASH") {
    return 0;
  }
  return Math.max(Number(cashReceived.value) - total.value, 0);
});

const selectedMember = computed(() =>
  props.members.find((member) => String(member.id) === String(memberId.value)),
);

const storeAccount = computed(
  () => selectedMember.value?.store_account ?? null,
);

const projectedBalance = computed(() =>
  storeAccount.value ? Number(storeAccount.value.balance) - total.value : 0,
);

const canSubmit = computed(() => {
  if (cart.value.length === 0 || form.processing) {
    return false;
  }
  if (paymentMethod.value === "MEMBER_CREDIT" && !memberId.value) {
    return false;
  }
  if (paymentMethod.value === "MEMBER_STORE_ACCOUNT") {
    if (
      !memberId.value ||
      !storeAccount.value ||
      storeAccount.value.status !== "active"
    ) {
      return false;
    }
    if (!purchaserName.value.trim()) {
      return false;
    }
  }
  if (
    paymentMethod.value === "CASH" &&
    Number(cashReceived.value) < total.value
  ) {
    return false;
  }
  return cart.value.every(
    (item) => item.quantity <= item.stock && item.quantity > 0,
  );
});

const cartStockIssues = computed(() =>
  cart.value.filter((item) => item.quantity > item.stock || item.quantity <= 0),
);

const form = useForm({
  client_reference: "",
  cooperative_member_id: "" as string | number,
  payment_method: "CASH",
  discount_amount: 0,
  cash_received: 0 as number | null,
  store_delegate_code: "" as string | number,
  purchaser_name: "",
  purchase_note: "",
  items: [] as { pos_product_id: number; quantity: number }[],
});

const addProduct = (product: Product) => {
  const existing = cart.value.find((item) => item.id === product.id);
  if (existing) {
    if (existing.quantity >= product.stock) {
      stockError.value = `Stok ${product.name} tinggal ${product.stock}.`;
      return;
    }
    existing.quantity += 1;
    stockError.value = null;
    return;
  }
  if (product.stock <= 0) {
    stockError.value = `${product.name} habis.`;
    return;
  }
  cart.value.push({ ...product, quantity: 1 });
  stockError.value = null;
};

const removeItem = (productId: number) => {
  cart.value = cart.value.filter((item) => item.id !== productId);
};

const updateQuantity = (item: CartItem) => {
  if (item.quantity > item.stock) {
    item.quantity = item.stock;
    stockError.value = `Stok ${item.name} maksimal ${item.stock}.`;
  } else if (item.quantity <= 0) {
    item.quantity = 1;
  } else {
    stockError.value = null;
  }
};

const quickCash = (value: number) => {
  cashReceived.value = value;
};

const submit = () => {
  if (!canSubmit.value) {
    return;
  }

  if (
    !window.confirm(
      "Konfirmasi pembelian " +
        formatCurrency(total.value) +
        " untuk " +
        (purchaserName.value || selectedMember.value?.name || "anggota") +
        "?",
    )
  ) {
    return;
  }

  form.client_reference = `WEB-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
  form.cooperative_member_id = memberId.value || "";
  form.payment_method = paymentMethod.value;
  form.discount_amount = discountSafe.value;
  form.cash_received =
    paymentMethod.value === "CASH" ? Number(cashReceived.value) : null;
  form.store_delegate_code =
    paymentMethod.value === "MEMBER_STORE_ACCOUNT"
      ? storeDelegateCode.value
      : "";
  form.purchaser_name =
    paymentMethod.value === "MEMBER_STORE_ACCOUNT"
      ? purchaserName.value.trim()
      : "";
  form.purchase_note =
    paymentMethod.value === "MEMBER_STORE_ACCOUNT"
      ? purchaseNote.value.trim()
      : "";
  form.items = cart.value.map((item) => ({
    pos_product_id: item.id,
    quantity: item.quantity,
  }));
  form.post(storeTransaction().url, {
    preserveScroll: true,
    onSuccess: () => {
      cart.value = [];
      memberId.value = "";
      discountAmount.value = 0;
      cashReceived.value = 0;
      purchaserName.value = "";
      purchaseNote.value = "";
      storeDelegateCode.value = "";
      stockError.value = null;
      search.value = "";
      if (window.matchMedia("(pointer:fine)").matches)
        focusRegister("pos-search");
    },
  });
};
</script>

<template>
  <Head title="POS Toko Koperasi" />
  <AppLayout
    :breadcrumbs="[
      { title: 'Koperasi', href: '#' },
      { title: 'POS Toko', href: index().url },
    ]"
  >
    <PageContainer class="max-w-none gap-4 pb-24 lg:pb-6">
      <WorkspaceHeader
        title="POS Toko Koperasi"
        description="Pilih produk atau scan barcode, periksa keranjang, lalu selesaikan pembayaran."
      >
        <Button
          v-if="fullscreenAvailable"
          class="hidden lg:inline-flex"
          variant="outline"
          size="sm"
          type="button"
          :aria-pressed="fullscreen"
          @click="toggleFullscreen"
          >{{ fullscreen ? "Keluar layar penuh" : "Layar penuh" }}</Button
        >
        <Button as-child variant="outline" size="sm"
          ><Link :href="transactionIndex().url">Riwayat Transaksi</Link></Button
        >
        <Button as-child variant="outline" size="sm" class="lg:hidden"
          ><a href="#pos-cart"
            ><ShoppingCart class="size-4" /> Keranjang ({{ cart.length }})</a
          ></Button
        >
      </WorkspaceHeader>
      <p v-if="fullscreenError" role="alert" class="text-sm">
        Browser tidak mengizinkan mode layar penuh.
      </p>
      <p class="hidden text-xs text-muted-foreground lg:block">
        F2 Cari produk · F4 Pilih anggota · F8 Pembayaran
      </p>
      <div class="flex flex-wrap items-center gap-2 rounded-xl border p-3">
        <a
          v-if="cart.length && !cartVisible"
          href="#pos-cart"
          class="fixed inset-x-4 bottom-4 z-20 flex min-h-12 items-center justify-between gap-2 rounded-xl bg-emerald-800 px-4 text-sm font-semibold text-white shadow-lg lg:hidden"
          ><span>Keranjang ({{ cart.length }})</span
          ><span class="tabular-nums">{{ formatCurrency(total) }}</span></a
        >
        <div class="relative min-w-0 basis-full sm:basis-auto sm:flex-1">
          <Search
            class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-400"
          />
          <Input
            id="pos-search"
            aria-keyshortcuts="F2"
            v-model="search"
            class="pl-9"
            placeholder="Pindai barcode atau cari produk (F2)"
            aria-label="Cari produk POS"
          />
        </div>
        <select
          aria-label="Kategori produk"
          v-model="selectedCategory"
          class="h-10 rounded-md border border-zinc-200 bg-white px-3 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300 dark:border-zinc-800 dark:bg-zinc-950"
        >
          <option value="">Semua kategori</option>
          <option
            v-for="category in categories"
            :key="category.id"
            :value="String(category.id)"
          >
            {{ category.name }}
          </option>
        </select>
      </div>

      <div
        class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_360px] xl:grid-cols-[minmax(0,1fr)_400px]"
      >
        <section class="min-w-0 space-y-3" aria-label="Katalog produk POS">
          <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-semibold">Katalog Produk</h2>
            <span class="text-xs text-zinc-500"
              >{{ products.length }} produk</span
            >
          </div>
          <div
            class="grid grid-cols-2 content-start items-start gap-3 xl:grid-cols-3 2xl:grid-cols-4"
          >
            <button
              v-for="product in products"
              :key="product.id"
              type="button"
              :disabled="product.stock <= 0"
              class="group flex flex-col overflow-hidden rounded-xl border border-zinc-200/80 bg-white/95 text-left shadow-sm shadow-zinc-950/5 transition-all duration-200 hover:-translate-y-0.5 hover:border-emerald-300/80 hover:shadow-md hover:shadow-emerald-950/5 disabled:cursor-not-allowed disabled:opacity-60 disabled:hover:translate-y-0 dark:border-zinc-800/80 dark:bg-zinc-900"
              @click="addProduct(product)"
            >
              <div
                class="relative aspect-[2/1] w-full overflow-hidden bg-zinc-100 dark:bg-zinc-800"
              >
                <img
                  v-if="product.image_url"
                  :src="product.image_url"
                  :alt="product.name"
                  class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                  loading="lazy"
                />
                <div
                  v-else
                  class="flex h-full w-full items-center justify-center text-zinc-300 dark:text-zinc-700"
                  aria-hidden="true"
                >
                  <span
                    class="inline-flex size-12 items-center justify-center rounded-xl bg-emerald-100 text-xl font-bold text-emerald-800 dark:bg-emerald-900 dark:text-emerald-100"
                    >{{ product.name.slice(0, 2).toUpperCase() }}</span
                  >
                </div>
                <span
                  v-if="product.stock <= 0"
                  class="absolute right-2 top-2 rounded-full bg-rose-700 px-2 py-0.5 text-[10px] font-bold uppercase text-white"
                >
                  Habis
                </span>
              </div>
              <div class="flex-1 p-3">
                <div
                  class="line-clamp-2 font-semibold text-zinc-950 dark:text-white"
                >
                  {{ product.name }}
                </div>
                <div class="mt-1 text-[11px] text-zinc-500">
                  {{ product.sku }} · Stok {{ product.stock }}
                </div>
                <div
                  class="mt-2 text-base font-bold text-emerald-700 dark:text-emerald-300"
                >
                  {{ formatCurrency(product.sale_price) }}
                </div>
              </div>
            </button>
            <div
              v-if="products.length === 0"
              class="col-span-full rounded-xl border border-dashed border-zinc-200/80 bg-white/60 p-8 text-center text-sm text-zinc-500 dark:border-zinc-800/80 dark:bg-zinc-900/40"
            >
              <Store
                class="mx-auto mb-2 size-8 text-zinc-300 dark:text-zinc-700"
              />
              Produk tidak ditemukan.
            </div>
          </div>
        </section>

        <aside
          id="pos-cart"
          aria-label="Keranjang POS"
          tabindex="-1"
          class="min-w-0 lg:sticky lg:top-4 lg:max-h-[calc(100dvh-7rem)] lg:overflow-y-auto flex flex-col rounded-xl border border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 dark:bg-zinc-900"
        >
          <div
            class="flex items-center gap-2 border-b border-zinc-200/70 px-4 py-3 dark:border-zinc-800/70"
          >
            <ShoppingCart class="h-5 w-5 text-emerald-600" />
            <h2 class="font-semibold text-zinc-950 dark:text-white">
              Keranjang
            </h2>
            <span
              v-if="cart.length > 0"
              class="ml-auto rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200"
            >
              {{ cart.length }} item
            </span>
          </div>
          <div
            v-if="stockError"
            class="border-b border-rose-200 bg-rose-50 px-4 py-2 text-xs font-medium text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300"
            role="alert"
          >
            {{ stockError }}
          </div>
          <div
            class="max-h-[340px] divide-y divide-zinc-200/70 overflow-auto dark:divide-zinc-800/70"
          >
            <div
              v-for="item in cart"
              :key="item.id"
              class="flex items-center gap-2 px-4 py-3"
            >
              <div
                class="size-10 shrink-0 overflow-hidden rounded-md bg-zinc-100 dark:bg-zinc-800"
              >
                <img
                  v-if="item.image_url"
                  :src="item.image_url"
                  :alt="item.name"
                  class="h-full w-full object-cover"
                  loading="lazy"
                />
                <div
                  v-else
                  class="flex h-full w-full items-center justify-center text-zinc-300 dark:text-zinc-700"
                  aria-hidden="true"
                >
                  <ImageOff class="size-5" />
                </div>
              </div>
              <div class="min-w-0 flex-1">
                <div
                  class="whitespace-normal break-words text-sm font-medium text-zinc-950 dark:text-white"
                >
                  {{ item.name }}
                </div>
                <div class="text-xs text-zinc-500">
                  {{ formatCurrency(item.sale_price) }} · stok {{ item.stock }}
                </div>
              </div>
              <Input
                v-model.number="item.quantity"
                :aria-label="`Jumlah ${item.name}`"
                type="number"
                min="1"
                :max="item.stock"
                class="w-16"
                @input="updateQuantity(item)"
              />
              <Button
                variant="ghost"
                size="icon"
                type="button"
                class="text-zinc-500 hover:text-rose-700"
                @click="removeItem(item.id)"
              >
                <Trash2 class="size-4" />
                <span class="sr-only">Hapus</span>
              </Button>
            </div>
            <div
              v-if="cart.length === 0"
              class="flex flex-col items-center py-8 text-sm text-zinc-500"
            >
              <ShoppingCart
                class="mb-2 size-8 text-zinc-300 dark:text-zinc-700"
              />
              Belum ada item.
            </div>
          </div>
          <div
            class="space-y-3 border-t border-zinc-200/70 p-4 dark:border-zinc-800/70"
          >
            <select
              aria-label="Metode pembayaran"
              id="pos-method"
              title="Pembayaran (F8)"
              v-model="paymentMethod"
              class="flex h-10 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300 dark:border-zinc-800 dark:bg-zinc-950"
            >
              <option value="CASH">Tunai (CASH)</option>
              <option value="TRANSFER">Transfer Bank</option>
              <option value="QRIS">QRIS</option>
              <option value="MEMBER_CREDIT">Kredit Anggota</option>
              <option value="MEMBER_STORE_ACCOUNT">Saldo Toko Anggota</option>
            </select>
            <select
              aria-label="Anggota pembeli"
              id="pos-member"
              aria-keyshortcuts="F4"
              title="Pilih anggota (F4)"
              v-model="memberId"
              class="flex h-10 w-full rounded-md border border-zinc-200 bg-white px-3 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300 dark:border-zinc-800 dark:bg-zinc-950"
            >
              <option value="">
                {{
                  paymentMethod === "MEMBER_CREDIT"
                    ? "Pilih anggota aktif"
                    : "Pilih anggota untuk poin POS"
                }}
              </option>
              <option
                v-for="member in members"
                :key="member.id"
                :value="member.id"
              >
                {{ member.member_no }} - {{ member.name }}
              </option>
            </select>
            <div
              v-if="paymentMethod === 'MEMBER_STORE_ACCOUNT' && memberId"
              class="space-y-1.5"
            >
              <div
                class="grid grid-cols-3 gap-2 rounded-lg bg-sky-50 p-3 text-xs dark:bg-sky-950/30"
              >
                <div>
                  <span class="block text-zinc-500">Saldo</span>
                  <strong>{{
                    storeAccount ? formatCurrency(storeAccount.balance) : "—"
                  }}</strong>
                </div>
                <div>
                  <span class="block text-zinc-500">Limit</span>
                  <strong>{{
                    storeAccount
                      ? formatCurrency(storeAccount.credit_limit)
                      : "—"
                  }}</strong>
                </div>
                <div>
                  <span class="block text-zinc-500">Sisa digunakan</span>
                  <strong>{{
                    storeAccount
                      ? formatCurrency(storeAccount.available_spending)
                      : "—"
                  }}</strong>
                </div>
              </div>
              <div
                v-if="storeAccount"
                class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-800"
              >
                <div class="flex justify-between">
                  <span class="text-zinc-500">Proyeksi saldo</span>
                  <strong
                    :class="
                      projectedBalance < 0
                        ? 'text-rose-700'
                        : 'text-emerald-700'
                    "
                  >
                    {{ formatCurrency(projectedBalance) }}
                  </strong>
                </div>
                <p class="mt-1 text-zinc-500">
                  {{
                    projectedBalance < 0
                      ? "Pemakaian/utang toko"
                      : "Saldo tersimpan"
                  }}
                </p>
              </div>
              <label
                class="text-xs font-medium text-zinc-600 dark:text-zinc-300"
              >
                Yang berbelanja <span class="text-rose-700">*</span>
              </label>
              <Input
                aria-label="Yang berbelanja"
                v-model="purchaserName"
                placeholder="Nama yang mengambil barang"
                required
              />
              <label
                class="text-xs font-medium text-zinc-600 dark:text-zinc-300"
              >
                Catatan
                <span class="font-normal text-zinc-400">(opsional)</span>
              </label>
              <textarea
                aria-label="Catatan belanja"
                v-model="purchaseNote"
                maxlength="500"
                rows="2"
                class="w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300 dark:border-zinc-800 dark:bg-zinc-950"
                placeholder="Contoh: diambil oleh staff gudang"
              />
              <label
                class="text-xs font-medium text-zinc-600 dark:text-zinc-300"
              >
                Delegate / Staff (opsional)
              </label>
              <Input
                aria-label="Kode delegate"
                v-model="storeDelegateCode"
                placeholder="Kode Delegate"
              />
              <InfoTooltip label="Keterangan delegate belanja">
                Delegate hanya menjadi referensi staff terdaftar; kasir tidak
                memerlukan PIN atau password.
              </InfoTooltip>
            </div>
            <div class="space-y-1.5">
              <label
                class="text-xs font-medium text-zinc-600 dark:text-zinc-300"
              >
                Diskon (Rp)
              </label>
              <Input
                aria-label="Diskon (Rp)"
                v-model.number="discountAmount"
                type="number"
                min="0"
                :max="subtotal"
                step="1"
                placeholder="0"
              />
              <p
                v-if="Number(discountAmount) > subtotal && subtotal > 0"
                class="text-[11px] text-rose-700"
              >
                Diskon melebihi subtotal, akan dipotong otomatis.
              </p>
            </div>
            <div v-if="paymentMethod === 'CASH'" class="space-y-1.5">
              <label
                class="text-xs font-medium text-zinc-600 dark:text-zinc-300"
              >
                Tunai diterima (Rp)
              </label>
              <Input
                aria-label="Tunai diterima (Rp)"
                id="pos-cash"
                aria-keyshortcuts="F8"
                v-model.number="cashReceived"
                type="number"
                min="0"
                step="1"
                placeholder="0"
              />
              <div class="flex flex-wrap gap-1.5">
                <Button
                  v-for="preset in [
                    total,
                    Math.ceil(total / 50000) * 50000,
                    Math.ceil(total / 100000) * 100000,
                  ].filter((v, i, a) => v > 0 && a.indexOf(v) === i)"
                  :key="preset"
                  type="button"
                  variant="outline"
                  size="sm"
                  class="min-h-11 px-3 text-xs"
                  @click="quickCash(preset)"
                >
                  {{ preset === total ? "Uang pas" : formatCurrency(preset) }}
                </Button>
              </div>
              <div
                v-if="Number(cashReceived) > 0"
                class="flex flex-wrap justify-between rounded-md bg-zinc-100 px-3 py-3 text-base tabular-nums dark:bg-zinc-800"
              >
                <span>{{
                  Number(cashReceived) < total ? "Kekurangan" : "Kembalian"
                }}</span>
                <span class="font-semibold text-zinc-900 dark:text-zinc-100">
                  {{
                    formatCurrency(
                      Number(cashReceived) < total
                        ? total - Number(cashReceived)
                        : cashChange,
                    )
                  }}
                </span>
              </div>
            </div>
            <div
              class="space-y-1.5 rounded-md bg-zinc-50 px-3 py-2 text-sm dark:bg-zinc-800/60"
            >
              <div class="flex justify-between text-zinc-500">
                <span>Subtotal</span>
                <span>{{ formatCurrency(subtotal) }}</span>
              </div>
              <div
                v-if="discountSafe > 0"
                class="flex justify-between text-rose-700"
              >
                <span>Diskon</span>
                <span>-{{ formatCurrency(discountSafe) }}</span>
              </div>
              <div
                class="flex flex-wrap justify-between text-xl tabular-nums font-bold"
              >
                <span>Total</span>
                <span class="text-emerald-700 dark:text-emerald-300">{{
                  formatCurrency(total)
                }}</span>
              </div>
            </div>
            <p
              v-if="cartStockIssues.length > 0"
              class="text-[11px] font-medium text-rose-700"
              role="alert"
            >
              Periksa kuantitas item bertanda merah sebelum membayar.
            </p>
            <InputError
              v-for="(message, field) in form.errors"
              :key="field"
              :message="message"
              role="alert"
            />
            <Button
              class="min-h-12 w-full shadow-sm"
              :disabled="!canSubmit"
              @click="submit"
            >
              <Plus v-if="!form.processing" class="mr-1.5 size-4" />
              {{
                form.processing
                  ? "Memproses…"
                  : `Bayar ${total > 0 ? formatCurrency(total) : ""}`
              }}
            </Button>
          </div>
        </aside>
      </div>
    </PageContainer>
  </AppLayout>
</template>
