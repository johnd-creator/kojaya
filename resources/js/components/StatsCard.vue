<script setup lang="ts">
import type { Component } from "vue";

interface Props {
  label: string;
  value: string | number;
  icon: Component;
  valueClass?: string;
  iconContainerClass?: string;
  iconClass?: string;
}

withDefaults(defineProps<Props>(), {
  valueClass: "text-zinc-900 dark:text-white",
  iconContainerClass: "bg-zinc-50 dark:bg-zinc-800/60",
  iconClass: "text-zinc-600 dark:text-zinc-300",
});
</script>

<template>
  <div
    class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-2 rounded-xl border border-zinc-200/80 bg-gradient-to-br from-white to-zinc-50 p-3 sm:p-5 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 dark:from-zinc-900 dark:to-zinc-950"
  >
    <div class="contents">
      <p class="text-sm font-medium text-zinc-500 dark:text-zinc-400">
        {{ label }}
      </p>
      <h2 class="col-span-full row-start-2 text-xl sm:text-2xl font-bold tabular-nums [overflow-wrap:anywhere]" :class="valueClass">{{ value }}</h2>
    </div>
    <div
      class="col-start-2 row-start-1 flex size-8 sm:size-10 items-center justify-center rounded-full"
      :class="iconContainerClass"
    >
      <component :is="icon" class="size-5" :class="iconClass" />
    </div>
  </div>
</template>
