<script setup lang="ts">
import { usePage } from "@inertiajs/vue3";
import { computed } from "vue";

const page = usePage();
const version = computed(() =>
  String(page.props.appVersion ?? "").replace(/^v/, ""),
);
</script>

<template>
  <p
    v-if="version"
    aria-label="Versi software"
    class="text-xs text-muted-foreground"
  >
    <span class="group-data-[collapsible=icon]:hidden">Versi </span>v{{
      version
    }}
  </p>
</template>
