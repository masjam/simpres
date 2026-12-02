<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowUpCircle,
    CalendarCheck2,
    CalendarDays,
    CalendarOff,
    CalendarRange,
    Clock,
    CreditCard,
    FileSpreadsheet,
    GraduationCap,
    LayoutGrid,
    MonitorSmartphone,
    ScanLine,
    School,
    UserCheck,
    UserPlus,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as academicYearsIndex } from '@/routes/admin/academic-years';
import { index as classroomsIndex } from '@/routes/admin/classrooms';
import { index as holidaysIndex } from '@/routes/admin/holidays';
import { index as kioskDevicesIndex } from '@/routes/admin/kiosk-devices';
import { index as parentsIndex } from '@/routes/admin/parents';
import { index as rfidCardsIndex } from '@/routes/admin/rfid-cards';
import { index as rfidBulkIndex } from '@/routes/admin/rfid-cards/bulk';
import { index as schedulesIndex } from '@/routes/admin/schedules';
import { index as semestersIndex } from '@/routes/admin/semesters';
import { index as specialSchedulesIndex } from '@/routes/admin/special-schedules';
import { index as studentsIndex } from '@/routes/admin/students';
import { index as studentsImportIndex } from '@/routes/admin/students/import';
import { index as studentsPromoteIndex } from '@/routes/admin/students/promote';
import { index as teachersIndex } from '@/routes/admin/teachers';
import { index as myChildrenIndex, link as myChildrenLink } from '@/routes/parent/children';
import type { NavItem } from '@/types';

const page = usePage();
const roles = computed(() => (page.props.auth as { roles?: string[] }).roles ?? []);
const isAdmin = computed(() => roles.value.includes('admin'));
const isParent = computed(() => roles.value.includes('parent'));

const mainNavItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [
        {
            title: 'Dasbor',
            href: dashboard(),
            icon: LayoutGrid,
        },
    ];

    if (isAdmin.value) {
        items.push(
            { title: 'Tahun Ajaran', href: academicYearsIndex(), icon: CalendarRange },
            { title: 'Semester', href: semestersIndex(), icon: CalendarDays },
            { title: 'Kelas & Rombel', href: classroomsIndex(), icon: School },
            { title: 'Guru & Staf', href: teachersIndex(), icon: Users },
            { title: 'Data Siswa', href: studentsIndex(), icon: GraduationCap },
            { title: 'Impor Siswa', href: studentsImportIndex(), icon: FileSpreadsheet },
            { title: 'Kenaikan Kelas', href: studentsPromoteIndex(), icon: ArrowUpCircle },
            { title: 'Kartu RFID', href: rfidCardsIndex(), icon: CreditCard },
            { title: 'Daftar Kartu Massal', href: rfidBulkIndex(), icon: ScanLine },
            { title: 'Jadwal Presensi', href: schedulesIndex(), icon: Clock },
            { title: 'Jadwal Khusus', href: specialSchedulesIndex(), icon: CalendarCheck2 },
            { title: 'Hari Libur', href: holidaysIndex(), icon: CalendarOff },
            { title: 'Perangkat Kiosk', href: kioskDevicesIndex(), icon: MonitorSmartphone },
            { title: 'Akun Keluarga', href: parentsIndex(), icon: UserCheck },
        );
    }

    if (isParent.value) {
        items.push(
            { title: 'Anak Saya', href: myChildrenIndex(), icon: GraduationCap },
            { title: 'Tautkan Anak', href: myChildrenLink(), icon: UserPlus },
        );
    }

    return items;
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
