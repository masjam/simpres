<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login } from '@/routes/parent';
import { store } from '@/routes/parent/activate';

const form = useForm({
    nis: '',
    birth_date: '',
    activation_code: '',
    parent_name: '',
    phone: '',
    pin: '',
    pin_confirmation: '',
});

const submit = () => {
    form.post(store().url);
};
</script>

<template>
    <Head title="Aktivasi Akun Orang Tua" />

    <div class="flex min-h-screen items-center justify-center bg-background p-6">
        <div class="w-full max-w-md space-y-6 rounded-2xl border border-border bg-card p-6 shadow-sm">
            <div class="space-y-1 text-center">
                <h1 class="text-xl font-semibold text-foreground">Aktivasi Akun Keluarga</h1>
                <p class="text-sm text-muted-foreground">
                    Masukkan NIS, tanggal lahir anak, dan kode aktivasi dari sekolah lalu buat PIN 6 digit.
                </p>
            </div>

            <InputError :message="(form.errors as Record<string, string>).activation" />

            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid gap-1.5">
                    <Label for="nis">NIS Siswa</Label>
                    <Input id="nis" v-model="form.nis" placeholder="001234" required />
                    <InputError :message="form.errors.nis" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="birth_date">Tanggal Lahir Siswa</Label>
                    <Input id="birth_date" v-model="form.birth_date" type="date" required />
                    <InputError :message="form.errors.birth_date" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="activation_code">Kode Aktivasi Sekolah</Label>
                    <Input
                        id="activation_code"
                        v-model="form.activation_code"
                        placeholder="ABCD1234"
                        class="font-mono uppercase"
                        required
                    />
                    <InputError :message="form.errors.activation_code" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="parent_name">Nama Orang Tua / Wali</Label>
                    <Input id="parent_name" v-model="form.parent_name" placeholder="Bapak/Ibu ..." required />
                    <InputError :message="form.errors.parent_name" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="phone">No. HP (opsional)</Label>
                    <Input id="phone" v-model="form.phone" placeholder="0812..." />
                    <InputError :message="form.errors.phone" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="pin">Buat PIN (6 digit angka)</Label>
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

                <div class="grid gap-1.5">
                    <Label for="pin_confirmation">Ulangi PIN</Label>
                    <Input
                        id="pin_confirmation"
                        v-model="form.pin_confirmation"
                        type="password"
                        inputmode="numeric"
                        maxlength="6"
                        required
                    />
                </div>

                <Button type="submit" class="w-full" :disabled="form.processing">
                    Aktifkan Akun
                </Button>
            </form>

            <p class="text-center text-sm text-muted-foreground">
                Sudah memiliki akun keluarga?
                <Link :href="login()" class="font-medium text-primary underline">Masuk di sini</Link>
            </p>
        </div>
    </div>
</template>
