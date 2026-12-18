<script setup lang="ts">
import { usePage } from "@inertiajs/vue3";
import { computed } from "vue";

const page = usePage();
const version = computed(() =>
  String(page.props.appVersion ?? "").replace(/^v/, ""),
);
const release = computed(() =>
  page.props.auth?.roles?.includes("System Admin") &&
  /^\d+\.\d+\.\d+(?:-[\w.-]+)?$/.test(version.value)
    ? "https://github.com/johnd-creator/kojaya/releases/tag/v" + version.value
    : null,
);
</script>

<template>
  <p
    v-if="version"
    aria-label="Versi software"
    class="text-xs text-muted-foreground"
  >
    <a
      v-if="release"
      :href="release"
      target="_blank"
      rel="noopener noreferrer"
      title="Buka catatan rilis GitHub di tab baru"
      class="underline underline-offset-2"
      ><span class="group-data-[collapsible=icon]:hidden">Versi </span>v{{
        version
      }}</a
    >
    <span v-else
      ><span class="group-data-[collapsible=icon]:hidden">Versi </span>v{{
        version
      }}</span
    >
  </p>
</template>
