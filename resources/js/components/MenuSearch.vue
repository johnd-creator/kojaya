<script setup lang="ts">
import { Link, router, usePage } from "@inertiajs/vue3";
import { Search, Star } from "lucide-vue-next";
import { computed, onMounted, onUnmounted, ref, watch } from "vue";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { toUrl } from "@/lib/utils";
import type { NavItem } from "@/types";

const props = defineProps<{ items: NavItem[] }>();
const page = usePage();
const open = ref(false);
const query = ref("");
const stars = ref<string[]>([]);
const recent = ref<string[]>([]);
const storageKey = computed(() => "kojaya:menu:" + page.props.auth.user?.id);
function flatten(
  items: NavItem[],
  group = "",
): { title: string; group: string; url: string }[] {
  return items.flatMap((item) => {
    if (item.items?.length) return flatten(item.items, item.title);
    const url = toUrl(item.href);
    return url.startsWith("/") && !url.startsWith("//")
      ? [{ title: item.title, group, url }]
      : [];
  });
}
const results = computed(() => {
  const term = query.value.toLowerCase().trim();
  const rank = (url: string) =>
    stars.value.includes(url)
      ? -1
      : recent.value.includes(url)
        ? recent.value.indexOf(url)
        : 10;
  return flatten(props.items)
    .filter((item) =>
      (item.group + " " + item.title).toLowerCase().includes(term),
    )
    .sort((a, b) => rank(a.url) - rank(b.url));
});
function openFirst(event: KeyboardEvent) {
  const first = results.value[0];
  if (!first || event.isComposing) return;
  open.value = false;
  router.visit(first.url);
}
function toggleStar(url: string) {
  stars.value = stars.value.includes(url)
    ? stars.value.filter((item) => item !== url)
    : [...stars.value, url];
  try {
    localStorage.setItem(storageKey.value, JSON.stringify(stars.value));
  } catch {
    /* Penyimpanan browser opsional. */
  }
}
function shortcut(event: KeyboardEvent) {
  if (
    (event.ctrlKey || event.metaKey) &&
    event.key.toLowerCase() === "k" &&
    !event.defaultPrevented &&
    !document.querySelector('[role="dialog"]')
  ) {
    event.preventDefault();
    open.value = true;
  }
}
watch(open, (value) => {
  query.value = "";
  if (!value) return;
  stars.value = [];
  try {
    const stored = JSON.parse(localStorage.getItem(storageKey.value) ?? "[]");
    if (Array.isArray(stored))
      stars.value = stored.filter((x) => typeof x === "string");
  } catch {
    /* Gunakan daftar tanpa favorit. */
  }
});
function rememberMenu() {
  const url = page.url.split("?")[0];
  const key = storageKey.value + ":recent";
  recent.value = [];
  try {
    const previous = JSON.parse(sessionStorage.getItem(key) ?? "[]");
    if (Array.isArray(previous))
      recent.value = previous
        .filter((item) => typeof item === "string" && item !== url)
        .slice(0, 5);
    if (flatten(props.items).some((item) => item.url === url))
      sessionStorage.setItem(
        key,
        JSON.stringify([url, ...recent.value].slice(0, 5)),
      );
  } catch {
    /* Riwayat hanya berlaku selama sesi browser. */
  }
}
watch([storageKey, () => page.url], rememberMenu);
onMounted(() => {
  rememberMenu();
  window.addEventListener("keydown", shortcut);
});
onUnmounted(() => window.removeEventListener("keydown", shortcut));
</script>
<template>
  <Dialog v-model:open="open">
    <DialogTrigger as-child>
      <button
        type="button"
        aria-label="Cari menu"
        aria-keyshortcuts="Control+k Meta+k"
        class="flex min-h-10 items-center gap-2 rounded-lg bg-white/10 px-2 text-sm text-sidebar-foreground hover:bg-white/20"
      >
        <Search class="size-4" /><span
          class="group-data-[collapsible=icon]:hidden"
          >Cari menu</span
        >
        <kbd class="ml-auto text-xs group-data-[collapsible=icon]:hidden"
          >Ctrl K</kbd
        >
      </button>
    </DialogTrigger>
    <DialogContent class="max-h-[90dvh] overflow-y-auto">
      <DialogTitle>Cari menu</DialogTitle>
      <DialogDescription
        >Favorit dan menu terakhir tampil lebih dulu.</DialogDescription
      >
      <input
        v-model="query"
        type="search"
        aria-label="Nama menu"
        placeholder="Misalnya pinjaman"
        class="min-h-11 rounded-md border bg-background px-3"
        @keydown.enter.prevent="openFirst"
      />
      <ul class="max-h-[50dvh] overflow-y-auto">
        <li
          v-for="item in results"
          :key="item.group + item.title + item.url"
          class="flex items-center rounded-lg hover:bg-muted"
        >
          <Link
            :href="item.url"
            class="flex min-h-11 flex-1 flex-col justify-center px-2 py-1"
            @click="open = false"
          >
            <small v-if="item.group" class="text-muted-foreground">{{
              item.group
            }}</small
            >{{ item.title }}
          </Link>
          <button
            type="button"
            class="p-3"
            :aria-label="'Favorit ' + item.title"
            :aria-pressed="stars.includes(item.url)"
            @click="toggleStar(item.url)"
          >
            <Star
              class="size-4"
              :class="{
                'fill-current text-amber-600': stars.includes(item.url),
              }"
            />
          </button>
        </li>
        <li v-if="!results.length" role="status">
          Menu tidak ditemukan. Coba kata lain.
        </li>
      </ul>
    </DialogContent>
  </Dialog>
</template>
