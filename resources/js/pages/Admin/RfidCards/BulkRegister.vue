<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, store } from '@/routes/admin/rfid-cards/bulk';
import { index as studentsIndex } from '@/routes/admin/students';

type ClassroomOption = { id: number; name: string; grade_level: number };
type StudentRow = {
    id: number;
    nis: string;
    name: string;
    active_rfid_card?: { id: number; uid: string; status: string } | null;
};

const props = defineProps<{
    classrooms: ClassroomOption[];
    selectedClassroomId: number | null;
    students: StudentRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Data Siswa', href: studentsIndex() },
            { title: 'Pendaftaran Kartu Massal', href: index() },
        ],
    },
});

const page = usePage();
const flashStatus = computed(() => (page.props.flash as { status?: string } | undefined)?.status);
const selectedIndex = ref(0);
const uidInputRef = ref<HTMLInputElement | null>(null);

const currentStudent = computed(() => props.students[selectedIndex.value] ?? null);

const form = useForm({
    student_id: currentStudent.value?.id ?? 0,
    uid: '',
});

const changeClassroom = (classroomId: string) => {
    router.get(index().url, { classroom_id: classroomId }, {
        onSuccess: () => {
            selectedIndex.value = 0;
        },
    });
};

const submitScan = () => {
    if (!currentStudent.value) {
        return;
    }

    form.student_id = currentStudent.value.id;
    form.post(store().url, {
        preserveScroll: true,
        onSuccess: async () => {
            form.reset('uid');
            if (selectedIndex.value < props.students.length - 1) {
                selectedIndex.value++;
            }
            await nextTick();
            uidInputRef.value?.focus();
        },
    });
};
</script>

<template>
    <Head title="Pendaftaran Kartu Massal" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Pendaftaran Kartu RFID Massal"
            description="Pilih kelas lalu tap kartu RFID 10 digit secara berurutan per siswa"
        />

        <div
            v-if="flashStatus"
            class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
        >
            {{ flashStatus }}
        </div>

        <div class="grid max-w-xs gap-1.5">
            <Label for="classroom">Pilih Kelas</Label>
            <select
                id="classroom"
                :value="selectedClassroomId ?? ''"
                @change="(e: Event) => changeClassroom((e.target as HTMLSelectElement).value)"
                class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm"
            >
                <option v-for="c in classrooms" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
        </div>

        <EmptyState
            v-if="students.length === 0"
            title="Belum ada siswa di kelas ini"
            description="Pilih kelas lain yang sudah memiliki siswa aktif."
        />

        <template v-else>
            <form
                v-if="currentStudent"
                @submit.prevent="submitScan"
                class="flex flex-wrap items-end gap-4 rounded-xl border border-primary/30 bg-primary/5 p-4"
            >
                <div class="min-w-56 flex-1">
                    <p class="text-xs text-muted-foreground">Siswa Aktif ({{ selectedIndex + 1 }} / {{ students.length }})</p>
                    <p class="text-lg font-semibold">{{ currentStudent.name }}</p>
                    <p class="font-mono text-xs text-muted-foreground">NIS: {{ currentStudent.nis }}</p>
                </div>
                <div class="grid min-w-56 gap-1.5">
                    <Label for="scan_uid">Tap Kartu RFID (10 digit + Enter)</Label>
                    <input
                        id="scan_uid"
                        ref="uidInputRef"
                        v-model="form.uid"
                        type="text"
                        maxlength="10"
                        autofocus
                        placeholder="0012345678"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 font-mono text-sm"
                        required
                    />
                    <InputError :message="form.errors.uid" />
                </div>
                <Button type="submit" :disabled="form.processing">Simpan & Lanjut</Button>
            </form>

            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2.5">No</th>
                            <th class="px-4 py-2.5">NIS</th>
                            <th class="px-4 py-2.5">Nama Siswa</th>
                            <th class="px-4 py-2.5">UID Aktif</th>
                            <th class="px-4 py-2.5 text-right">Pilih</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="(s, idx) in students"
                            :key="s.id"
                            :class="idx === selectedIndex ? 'bg-primary/5' : ''"
                        >
                            <td class="px-4 py-2.5">{{ idx + 1 }}</td>
                            <td class="px-4 py-2.5 font-mono text-xs">{{ s.nis }}</td>
                            <td class="px-4 py-2.5 font-medium">{{ s.name }}</td>
                            <td class="px-4 py-2.5 font-mono text-xs">
                                <Badge v-if="s.active_rfid_card" variant="default">
                                    {{ s.active_rfid_card.uid }}
                                </Badge>
                                <span v-else class="text-muted-foreground">Belum ada</span>
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <Button size="sm" variant="ghost" @click="selectedIndex = idx">
                                    Fokus
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>
