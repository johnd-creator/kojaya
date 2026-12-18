<script setup lang="ts">
import { Form, Head } from "@inertiajs/vue3";
import { ShieldBan, ShieldCheck } from "lucide-vue-next";
import { onUnmounted, ref } from "vue";
import Heading from "@/components/Heading.vue";
import TwoFactorRecoveryCodes from "@/components/TwoFactorRecoveryCodes.vue";
import TwoFactorSetupModal from "@/components/TwoFactorSetupModal.vue";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { useTwoFactorAuth } from "@/composables/useTwoFactorAuth";
import AppLayout from "@/layouts/AppLayout.vue";
import SettingsLayout from "@/layouts/settings/Layout.vue";
import { disable, enable, show } from "@/routes/two-factor";
import type { BreadcrumbItem } from "@/types";

type Props = {
  requiresConfirmation?: boolean;
  twoFactorEnabled?: boolean;
};

withDefaults(defineProps<Props>(), {
  requiresConfirmation: false,
  twoFactorEnabled: false,
});

const breadcrumbs: BreadcrumbItem[] = [
  {
    title: "Autentikasi dua faktor",
    href: show(),
  },
];

const { hasSetupData, clearTwoFactorAuthData } = useTwoFactorAuth();
const showSetupModal = ref<boolean>(false);

onUnmounted(() => {
  clearTwoFactorAuthData();
});
</script>

<template>
  <AppLayout :breadcrumbs="breadcrumbs">
    <Head title="Autentikasi dua faktor" />

    <h1 class="sr-only">Autentikasi dua faktor Settings</h1>

    <SettingsLayout>
      <div class="space-y-6">
        <Heading
          variant="small"
          title="Autentikasi dua faktor"
          description="Kelola verifikasi tambahan saat masuk."
        />

        <Card
          class="overflow-hidden border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 dark:bg-zinc-900/80"
        >
          <CardContent
            class="space-y-6 bg-gradient-to-br from-white to-zinc-50 py-6 dark:from-zinc-900 dark:to-zinc-950"
          >
            <div
              v-if="!twoFactorEnabled"
              class="flex flex-col items-start justify-start space-y-4"
            >
              <Badge variant="destructive">Nonaktif</Badge>

              <p class="text-muted-foreground">
                Setelah fitur ini aktif, masukkan kode dari aplikasi autentikator di ponsel setiap kali masuk.
              </p>

              <div>
                <Button v-if="hasSetupData" @click="showSetupModal = true">
                  <ShieldCheck />
                  Lanjutkan pengaturan
                </Button>
                <Form
                  v-else
                  v-bind="enable.form()"
                  @success="showSetupModal = true"
                  #default="{ processing }"
                >
                  <Button type="submit" :disabled="processing">
                    <ShieldCheck />
                    Aktifkan autentikasi dua faktor
                  </Button>
                </Form>
              </div>
            </div>

            <div v-else class="flex flex-col items-start justify-start space-y-4">
              <Badge variant="default">Aktif</Badge>

              <p class="text-muted-foreground">
                Saat masuk, gunakan kode dari aplikasi autentikator. Simpan kode pemulihan di tempat aman untuk berjaga-jaga jika ponsel tidak tersedia.
              </p>

              <TwoFactorRecoveryCodes />

              <div class="relative inline">
                <Form v-bind="disable.form()" #default="{ processing }">
                  <Button
                    variant="destructive"
                    type="submit"
                    :disabled="processing"
                  >
                    <ShieldBan />
                    Nonaktifkan autentikasi dua faktor
                  </Button>
                </Form>
              </div>
            </div>
          </CardContent>
        </Card>

        <TwoFactorSetupModal
          v-model:isOpen="showSetupModal"
          :requiresConfirmation="requiresConfirmation"
          :twoFactorEnabled="twoFactorEnabled"
        />
      </div>
    </SettingsLayout>
  </AppLayout>
</template>
