<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowUpCircle,
    BarChart3,
    BellRing,
    CalendarCheck2,
    CalendarDays,
    CalendarOff,
    CalendarRange,
    ClipboardCheck,
    Clock,
    CreditCard,
    Download,
    FileSpreadsheet,
    GraduationCap,
    HeartHandshake,
    History,
    LayoutGrid,
    ListChecks,
    MonitorSmartphone,
    Radar,
    School,
    Settings,
    SlidersHorizontal,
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
import { index as auditLogsIndex } from '@/routes/admin/audit-logs';
import { index as classroomsIndex } from '@/routes/admin/classrooms';
import { index as coachingRulesIndex } from '@/routes/admin/coaching-rules';
import { index as coachingTypesIndex } from '@/routes/admin/coaching-types';
import { index as holidaysIndex } from '@/routes/admin/holidays';
import { index as kioskDevicesIndex } from '@/routes/admin/kiosk-devices';
import { index as parentsIndex } from '@/routes/admin/parents';
import { index as rfidCardsIndex } from '@/routes/admin/rfid-cards';
import { index as schedulesIndex } from '@/routes/admin/schedules';
import { index as semestersIndex } from '@/routes/admin/semesters';
import { index as settingsIndex } from '@/routes/admin/settings';
import { index as specialSchedulesIndex } from '@/routes/admin/special-schedules';
import { index as studentsIndex } from '@/routes/admin/students';
import { index as studentsPromoteIndex } from '@/routes/admin/students/promote';
import { index as teachersIndex } from '@/routes/admin/teachers';
import { coachings as counselingCoachings, lateStudents as counselingLateStudents } from '@/routes/counseling';
import { index as homeroomAttendanceIndex } from '@/routes/homeroom/attendance';
import { index as homeroomStudentsIndex } from '@/routes/homeroom/students';
import { index as myChildrenIndex, link as myChildrenLink } from '@/routes/parent/children';
import { today as picketToday } from '@/routes/picket';
import { index as picketCoachingsIndex } from '@/routes/picket/coachings';
import { index as picketLateStudentsIndex } from '@/routes/picket/late-students';
import { index as picketPickupsIndex } from '@/routes/picket/pickups';
import { coaching as coachingReport, daily as dailyReport, lateHistory as lateHistoryReport, monthly as monthlyReport } from '@/routes/reports';
import { index as reportExportsIndex } from '@/routes/reports/exports';
import { index as teacherAttendanceIndex } from '@/routes/teacher/attendance';
import type { NavGroup, NavItem } from '@/types';

const page = usePage();
const roles = computed(() => (page.props.auth as { roles?: string[] }).roles ?? []);
const isAdmin = computed(() => roles.value.includes('admin'));
const isPrincipal = computed(() => roles.value.includes('principal'));
const isHomeroom = computed(() => roles.value.includes('homeroom_teacher'));
const isTeacher = computed(() => roles.value.includes('teacher'));
const isPicket = computed(() => roles.value.includes('picket_teacher'));
const isCounselor = computed(() => roles.value.includes('counselor'));
const isParent = computed(() => roles.value.includes('parent'));

const navGroups = computed<NavGroup[]>(() => {
    const groups: NavGroup[] = [
        {
            title: 'Utama',
            items: [
                {
                    title: 'Dasbor',
                    href: dashboard(),
                    icon: LayoutGrid,
                },
            ],
        },
    ];

    if (isParent.value) {
        groups.push({
            title: 'Orang Tua',
            items: [
                { title: 'Anak Saya', href: myChildrenIndex(), icon: GraduationCap },
                { title: 'Tautkan Anak', href: myChildrenLink(), icon: UserPlus },
            ],
        });
    }

    if (isAdmin.value || isPicket.value) {
        groups.push({
            title: 'Piket & Penjemputan',
            items: [
                { title: 'Pantauan Piket', href: picketToday(), icon: Radar },
                { title: 'Siswa Terlambat Hari Ini', href: picketLateStudentsIndex(), icon: Clock },
                { title: 'Antrean Penjemputan', href: picketPickupsIndex(), icon: BellRing },
                { title: 'Pembinaan Piket', href: picketCoachingsIndex(), icon: HeartHandshake },
            ],
        });
    }

    const classItems: NavItem[] = [];
    if (isHomeroom.value) {
        classItems.push(
            { title: 'Siswa Kelas Saya', href: homeroomStudentsIndex(), icon: GraduationCap },
            { title: 'Presensi Kelas', href: homeroomAttendanceIndex(), icon: ClipboardCheck },
        );
    }
    if (isTeacher.value) {
        classItems.push(
            { title: 'Kelas Ditugaskan', href: teacherAttendanceIndex(), icon: ClipboardCheck },
        );
    }
    if (classItems.length > 0) {
        groups.push({
            title: 'Kelas & Mengajar',
            items: classItems,
        });
    }

    if (isAdmin.value || isCounselor.value) {
        groups.push({
            title: 'Bimbingan Konseling',
            items: [
                { title: 'Siswa Terlambat (BK)', href: counselingLateStudents(), icon: Clock },
                { title: 'Riwayat Pembinaan (BK)', href: counselingCoachings(), icon: HeartHandshake },
            ],
        });
    }

    const reportItems: NavItem[] = [];
    if (isAdmin.value || isPrincipal.value || isHomeroom.value) {
        reportItems.push(
            { title: 'Laporan Harian', href: dailyReport(), icon: FileSpreadsheet },
            { title: 'Matriks Bulanan', href: monthlyReport(), icon: BarChart3 },
            { title: 'Riwayat Terlambat', href: lateHistoryReport(), icon: Clock },
        );
    }
    if (isAdmin.value || isPrincipal.value || isPicket.value || isCounselor.value) {
        reportItems.push(
            { title: 'Rekap Pembinaan', href: coachingReport(), icon: HeartHandshake },
        );
    }
    if (isAdmin.value || isPrincipal.value || isHomeroom.value || isPicket.value || isCounselor.value) {
        reportItems.push(
            { title: 'Riwayat Ekspor', href: reportExportsIndex(), icon: Download },
        );
    }
    if (reportItems.length > 0) {
        groups.push({
            title: 'Laporan & Ekspor',
            items: reportItems,
        });
    }

    if (isAdmin.value) {
        groups.push({
            title: 'Data Master & Akademik',
            items: [
                { title: 'Tahun Ajaran', href: academicYearsIndex(), icon: CalendarRange },
                { title: 'Semester', href: semestersIndex(), icon: CalendarDays },
                { title: 'Kelas & Rombel', href: classroomsIndex(), icon: School },
                { title: 'Guru & Staf', href: teachersIndex(), icon: Users },
                { title: 'Data Siswa', href: studentsIndex(), icon: GraduationCap },
                { title: 'Kenaikan Kelas', href: studentsPromoteIndex(), icon: ArrowUpCircle },
                { title: 'Kartu RFID', href: rfidCardsIndex(), icon: CreditCard },
                { title: 'Akun Orang Tua', href: parentsIndex(), icon: UserCheck },
            ],
        });

        groups.push({
            title: 'Jadwal & Aturan',
            items: [
                { title: 'Jadwal Presensi', href: schedulesIndex(), icon: Clock },
                { title: 'Jadwal Khusus', href: specialSchedulesIndex(), icon: CalendarCheck2 },
                { title: 'Hari Libur', href: holidaysIndex(), icon: CalendarOff },
                { title: 'Jenis Pembinaan', href: coachingTypesIndex(), icon: ListChecks },
                { title: 'Aturan Pembinaan', href: coachingRulesIndex(), icon: SlidersHorizontal },
            ],
        });
    }

    if (isAdmin.value || isPicket.value) {
        const systemItems: NavItem[] = [];
        if (isAdmin.value) {
            systemItems.push(
                { title: 'Perangkat Kiosk', href: kioskDevicesIndex(), icon: MonitorSmartphone },
            );
        }
        systemItems.push(
            { title: 'Pengaturan Sekolah', href: settingsIndex(), icon: Settings },
            { title: 'Log Aktivitas', href: auditLogsIndex(), icon: History },
        );
        groups.push({
            title: 'Sistem & Kiosk',
            items: systemItems,
        });
    }

    return groups;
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
            <NavMain :groups="navGroups" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
