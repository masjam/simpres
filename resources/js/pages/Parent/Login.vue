<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login as staffLogin } from '@/routes';
import { activate } from '@/routes/parent';
import { store } from '@/routes/parent/login';

const form = useForm({
    nis: '',
    pin: '',
});

const submit = () => {
    form.post(store().url, {
        onError: () => form.reset('pin'),
    });
};
</script>

<template>
    <Head title="Masuk Orang Tua" />

    <div class="flex min-h-screen items-center justify-center bg-background p-6">
        <div class="w-full max-w-md space-y-6 rounded-2xl border border-border bg-card p-6 shadow-sm">
            <div class="space-y-1 text-center">
                <h1 class="text-xl font-semibold text-foreground">Portal Orang Tua</h1>
                <p class="text-sm text-muted-foreground">
                    Masuk menggunakan NIS salah satu anak yang tertaut dan PIN 6 digit Anda.
                </p>
            </div>

            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid gap-1.5">
                    <Label for="nis">NIS Anak</Label>
                    <Input id="nis" v-model="form.nis" placeholder="001234" autofocus required />
                    <InputError :message="form.errors.nis" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="pin">PIN (6 digit)</Label>
                    <Input
                        id="pin"
                        v-model="form.pin"
                        type="password"
                        inputmode="numeric"
                        maxlength="6"
                        required
                    />
                    <InputError :message="form.errors.pin" />
                </div>

                <Button type="submit" class="w-full" :disabled="form.processing">
                    Masuk
                </Button>
            </form>

            <div class="space-y-2 text-center text-sm text-muted-foreground">
                <p>
                    Belum aktivasi akun?
                    <Link :href="activate()" class="font-medium text-primary underline">Aktivasi sekarang</Link>
                </p>
                <p>
                    <Link :href="staffLogin()" class="text-xs underline">Masuk sebagai Staf / Guru</Link>
                </p>
            </div>
        </div>
    </div>
</template>
