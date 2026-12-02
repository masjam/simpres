<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/kiosk/pair';

const form = useForm({
    pairing_code: '',
});

const submit = () => {
    form.post(store().url);
};
</script>

<template>
    <Head title="Pemasangan Kiosk" />

    <div class="flex min-h-screen items-center justify-center bg-background p-6">
        <div class="w-full max-w-md space-y-6 rounded-2xl border border-border bg-card p-6 shadow-sm">
            <div class="space-y-1 text-center">
                <h1 class="text-xl font-semibold text-foreground">Pemasangan Perangkat Kiosk</h1>
                <p class="text-sm text-muted-foreground">
                    Masukkan kode pemasangan 8 karakter dari Admin untuk menautkan komputer kiosk ini.
                </p>
            </div>

            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid gap-1.5">
                    <Label for="pairing_code">Kode Pemasangan</Label>
                    <Input
                        id="pairing_code"
                        v-model="form.pairing_code"
                        placeholder="ABCD1234"
                        class="text-center font-mono text-lg tracking-widest uppercase"
                        autofocus
                        required
                    />
                    <InputError :message="form.errors.pairing_code" />
                </div>

                <Button type="submit" class="w-full" :disabled="form.processing">
                    Pasang Perangkat Kiosk
                </Button>
            </form>
        </div>
    </div>
</template>
