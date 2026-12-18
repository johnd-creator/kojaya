<script setup lang="ts">
import { Form, Head } from "@inertiajs/vue3";
import PasswordController from "@/actions/App/Http/Controllers/Settings/PasswordController";
import Heading from "@/components/Heading.vue";
import InputError from "@/components/InputError.vue";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import AppLayout from "@/layouts/AppLayout.vue";
import SettingsLayout from "@/layouts/settings/Layout.vue";
import { edit } from "@/routes/user-password";
import type { BreadcrumbItem } from "@/types";

const breadcrumbItems: BreadcrumbItem[] = [
  {
    title: "Pengaturan kata sandi",
    href: edit(),
  },
];
</script>

<template>
  <AppLayout :breadcrumbs="breadcrumbItems">
    <Head title="Pengaturan kata sandi" />

    <h1 class="sr-only">Password Settings</h1>

    <SettingsLayout>
      <div class="space-y-6">
        <Heading
          variant="small"
          title="Perbarui kata sandi"
          description="Gunakan kata sandi yang panjang dan sulit ditebak."
        />

        <Card
          class="overflow-hidden border-zinc-200/80 bg-white/95 shadow-sm shadow-zinc-950/5 dark:border-zinc-800/80 dark:bg-zinc-900/80"
        >
          <CardContent
            class="space-y-6 bg-gradient-to-br from-white to-zinc-50 py-6 dark:from-zinc-900 dark:to-zinc-950"
          >
            <Form
              v-bind="PasswordController.update.form()"
              :options="{
                preserveScroll: true,
              }"
              reset-on-success
              :reset-on-error="[
                'password',
                'password_confirmation',
                'current_password',
              ]"
              class="space-y-6"
              v-slot="{ errors, processing, recentlySuccessful }"
            >
              <div class="grid gap-2">
                <Label for="current_password">Kata sandi saat ini</Label>
                <Input
                  id="current_password"
                  name="current_password"
                  type="password"
                  class="mt-1 block w-full"
                  autocomplete="current-password"
                  placeholder="Kata sandi saat ini"
                />
                <InputError :message="errors.current_password" />
              </div>

              <div class="grid gap-2">
                <Label for="password">Kata sandi baru</Label>
                <Input
                  id="password"
                  name="password"
                  type="password"
                  class="mt-1 block w-full"
                  autocomplete="new-password"
                  placeholder="Kata sandi baru"
                />
                <InputError :message="errors.password" />
              </div>

              <div class="grid gap-2">
                <Label for="password_confirmation">Konfirmasi kata sandi</Label>
                <Input
                  id="password_confirmation"
                  name="password_confirmation"
                  type="password"
                  class="mt-1 block w-full"
                  autocomplete="new-password"
                  placeholder="Konfirmasi kata sandi"
                />
                <InputError :message="errors.password_confirmation" />
              </div>

              <div class="flex items-center gap-4">
                <Button :disabled="processing" data-test="update-password-button">
                  Simpan kata sandi
                </Button>

                <Transition
                  enter-active-class="transition ease-in-out"
                  enter-from-class="opacity-0"
                  leave-active-class="transition ease-in-out"
                  leave-to-class="opacity-0"
                >
                  <p v-show="recentlySuccessful" class="text-sm text-neutral-600">
                    Tersimpan.
                  </p>
                </Transition>
              </div>
            </Form>
          </CardContent>
        </Card>
      </div>
    </SettingsLayout>
  </AppLayout>
</template>
