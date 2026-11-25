<script setup>
import { computed, ref } from 'vue';
import DonutChart from '@/Components/charts/DonutChart.vue';
import BarList from '@/Components/charts/BarList.vue';
import MonthColumns from '@/Components/charts/MonthColumns.vue';
import { THAI_MONTHS_SHORT } from '@/utils/thaiDate';
import { LEAVE_COLORS, SINGLE_COLOR, STATUS_COLORS, hm, num } from '@/utils/chartColors';

// แท็บ "กราฟ" ของหน้าสรุปภาพรวม · ใช้ข้อมูลชุดเดียวกับตาราง (SummaryReport) ไม่โหลดเพิ่ม
const props = defineProps({ report: Object, personHref: Function });

const t = computed(() => props.report.total);
const pct = (a, b) => (b ? `${Math.round((a / b) * 100)}%` : '–');

// 1) สัดส่วนวันทำการ (คน-วัน)
const statusSegments = computed(() => [
    { key: 'present', label: 'มาปฏิบัติงาน', value: t.value.present, color: STATUS_COLORS.present },
    { key: 'leave', label: 'ลา', value: t.value.leave_total, color: STATUS_COLORS.leave },
    { key: 'duty', label: 'ไปราชการ', value: t.value.leave.duty, color: STATUS_COLORS.duty },
    { key: 'absent', label: 'ไม่ลงเวลา', value: t.value.absent, color: STATUS_COLORS.absent },
]);
const statusTotal = computed(() => statusSegments.value.reduce((s, x) => s + x.value, 0));

// 2) วันลาแยกประเภท
const leaveSegments = computed(() => [
    ...Object.entries(props.report.leave_columns).map(([k, label]) => ({ key: k, label: `ลา${label}`, value: t.value.leave[k], color: LEAVE_COLORS[k] })),
    { key: 'other', label: 'อื่นๆ', value: t.value.leave.other, color: LEAVE_COLORS.other },
]);

// 3) แนวโน้มรายเดือน (แสดงเมื่อช่วงที่เลือกมีมากกว่า 1 เดือน)
const monthView = ref('days');
const months = computed(() => props.report.months ?? []);
const monthLabels = computed(() => months.value.map((m) => {
    const [y, mo] = m.month.split('-').map(Number);
    return `${THAI_MONTHS_SHORT[mo - 1]} ${String(y + 543).slice(-2)}`;
}));
const monthSeries = computed(() => {
    const pick = (k) => months.value.map((m) => m[k]);
    if (monthView.value === 'late') return [{ key: 'late', label: 'สาย (ครั้ง)', color: SINGLE_COLOR, values: pick('late_count') }];
    if (monthView.value === 'ot') return [{ key: 'ot', label: 'OT (ชม.)', color: SINGLE_COLOR, values: months.value.map((m) => m.ot_minutes / 60), format: (v) => hm(v * 60) }];
    return [
        { key: 'present', label: 'มาปฏิบัติงาน', color: STATUS_COLORS.present, values: pick('present') },
        { key: 'leave', label: 'ลา', color: STATUS_COLORS.leave, values: pick('leave') },
        { key: 'duty', label: 'ไปราชการ', color: STATUS_COLORS.duty, values: pick('duty') },
        { key: 'absent', label: 'ไม่ลงเวลา', color: STATUS_COLORS.absent, values: pick('absent') },
    ];
});
// 0) เทียบวันลารายเดือนแยกประเภท (กราฟแรก) · แท่งวางเรียงกัน ลำดับสีคงที่ (ผ่าน validator แบบแท่งติดกัน)
const leaveByMonth = computed(() => {
    const pick = (k) => months.value.map((m) => m.by_type?.[k] ?? 0);
    return [
        ...Object.entries(props.report.leave_columns).map(([k, label]) => ({ key: k, label: `ลา${label}`, color: LEAVE_COLORS[k], values: pick(k) })),
        { key: 'duty', label: 'ไปราชการ', color: STATUS_COLORS.duty, values: pick('duty') },
    ];
});
const leaveByMonthEmpty = computed(() => leaveByMonth.value.every((s) => s.values.every((v) => !v)));

const monthUnit = computed(() => ({ days: 'คน-วัน', late: 'ครั้ง', ot: 'ชม.' })[monthView.value]);

// 4) เทียบกลุ่มงาน (เฉลี่ยต่อคน ให้กลุ่มเล็กกับกลุ่มใหญ่เทียบกันได้)
const deptMetric = ref('leave');
const METRICS = {
    leave: { label: 'วันลา', unit: 'วัน/คน', get: (r) => r.leave_total },
    late: { label: 'สาย', unit: 'ครั้ง/คน', get: (r) => r.late_count },
    absent: { label: 'ไม่ลงเวลา', unit: 'วัน/คน', get: (r) => r.absent },
    ot: { label: 'OT', unit: 'ชม./คน', get: (r) => r.ot_minutes / 60 },
};
const deptRows = computed(() => {
    const m = METRICS[deptMetric.value];
    return props.report.groups
        .filter((g) => g.rows.length)
        .map((g) => {
            const avg = m.get(g.total) / g.rows.length;
            return { key: g.id, label: g.name, value: avg, display: `${avg.toFixed(1)} ${m.unit}`, note: `${g.rows.length} คน` };
        })
        .sort((a, b) => b.value - a.value);
});

// 5) อันดับ 10 คน (กดชื่อไปหน้ารายบุคคลช่วงเดียวกัน)
const topMetric = ref('late');
const TOPS = {
    late: { label: 'สายบ่อย', get: (r) => r.late_count, display: (r) => `${r.late_count} ครั้ง`, note: (r) => `${num(r.late_minutes)} นาที` },
    leave: { label: 'ลามาก', get: (r) => r.leave_total, display: (r) => `${num(r.leave_total)} วัน`, note: () => '' },
    absent: { label: 'ไม่ลงเวลา', get: (r) => r.absent, display: (r) => `${r.absent} วัน`, note: () => '' },
    ot: { label: 'OT มาก', get: (r) => r.ot_minutes, display: (r) => `${hm(r.ot_minutes)} ชม.`, note: () => '' },
};
const topRows = computed(() => {
    const m = TOPS[topMetric.value];
    return props.report.groups
        .flatMap((g) => g.rows)
        .filter((r) => m.get(r) > 0)
        .sort((a, b) => m.get(b) - m.get(a) || a.name.localeCompare(b.name, 'th'))
        .slice(0, 10)
        .map((r) => ({ key: r.user_id, label: r.name, value: m.get(r), display: m.display(r), note: m.note(r), href: props.personHref(r) }));
});
</script>

<template>
    <div class="space-y-4">
        <section class="card p-5">
            <h2 class="font-bold text-ink">วันลาและไปราชการ เทียบรายเดือน</h2>
            <p class="mb-4 text-[13px] text-muted">รวมทุกคน หน่วยวัน · ครึ่งวัน = 0.5 · นับรวมวันลาล่วงหน้าในช่วงที่เลือก</p>
            <div v-if="leaveByMonthEmpty" class="grid h-40 place-items-center text-sm text-muted">ไม่มีวันลาหรือไปราชการในช่วงนี้</div>
            <template v-else>
                <MonthColumns :labels="monthLabels" :series="leaveByMonth" unit="วัน" grouped :height="280" />
                <!-- ตัวเลขทุกค่า อ่านได้โดยไม่ต้องชี้เมาส์ -->
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full border-collapse text-sm">
                        <thead>
                            <tr class="border-b border-line text-muted">
                                <th class="px-2 py-1.5 text-left font-medium">ประเภท</th>
                                <th v-for="l in monthLabels" :key="l" class="px-2 py-1.5 text-center font-medium whitespace-nowrap">{{ l }}</th>
                                <th class="px-2 py-1.5 text-center font-semibold text-ink">รวม</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in leaveByMonth" :key="s.key" class="border-b border-soft">
                                <td class="px-2 py-1.5 whitespace-nowrap text-ink">
                                    <span class="mr-1.5 inline-block size-2.5 rounded-[3px]" :style="{ background: s.color }" />{{ s.label }}
                                </td>
                                <td v-for="(v, i) in s.values" :key="i" class="px-2 py-1.5 text-center tabular-nums" :class="v ? 'text-ink' : 'text-navy-300'">{{ v ? num(v) : '–' }}</td>
                                <td class="px-2 py-1.5 text-center font-semibold tabular-nums text-ink">{{ num(s.values.reduce((a, b) => a + b, 0)) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card p-5">
                <h2 class="font-bold text-ink">สัดส่วนวันทำการ</h2>
                <p class="mb-4 text-[13px] text-muted">รวมทุกคน หน่วยคน-วัน (1 คน 1 วัน = 1)</p>
                <DonutChart
                    :segments="statusSegments"
                    unit="คน-วัน"
                    :center-value="pct(t.present, statusTotal)"
                    center-label="มาปฏิบัติงาน"
                />
            </section>
            <section class="card p-5">
                <h2 class="font-bold text-ink">วันลาแยกประเภท</h2>
                <p class="mb-4 text-[13px] text-muted">ไม่รวมไปราชการ · ครึ่งวัน = 0.5</p>
                <DonutChart
                    :segments="leaveSegments"
                    unit="วัน"
                    :center-value="num(t.leave_total)"
                    center-label="วันลารวม"
                    empty-text="ไม่มีวันลาในช่วงนี้"
                />
            </section>
        </div>

        <section v-if="months.length > 1" class="card p-5">
            <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-bold text-ink">แนวโน้มรายเดือน</h2>
                    <p class="text-[13px] text-muted">รวมทุกคน · หน่วย {{ monthUnit }}</p>
                </div>
                <div class="flex gap-1 rounded-xl border border-line bg-white p-1" role="tablist">
                    <button
                        v-for="[k, label] in [['days', 'วันปฏิบัติงาน'], ['late', 'สาย'], ['ot', 'OT']]"
                        :key="k"
                        type="button"
                        role="tab"
                        :aria-selected="monthView === k"
                        class="rounded-[9px] px-3 py-1.5 text-sm"
                        :class="monthView === k ? 'bg-navy-700 font-bold text-white' : 'hover:bg-soft'"
                        @click="monthView = k"
                    >{{ label }}</button>
                </div>
            </div>
            <MonthColumns :labels="monthLabels" :series="monthSeries" :unit="monthUnit" />
        </section>

        <div class="grid gap-4 xl:grid-cols-2">
            <section class="card p-5">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-bold text-ink">เทียบกลุ่มงาน</h2>
                        <p class="text-[13px] text-muted">{{ METRICS[deptMetric].label }} เฉลี่ยต่อคน · เรียงมากไปน้อย</p>
                    </div>
                    <div class="flex flex-wrap gap-1 rounded-xl border border-line bg-white p-1" role="tablist">
                        <button
                            v-for="(m, k) in METRICS"
                            :key="k"
                            type="button"
                            role="tab"
                            :aria-selected="deptMetric === k"
                            class="rounded-[9px] px-3 py-1.5 text-sm"
                            :class="deptMetric === k ? 'bg-navy-700 font-bold text-white' : 'hover:bg-soft'"
                            @click="deptMetric = k"
                        >{{ m.label }}</button>
                    </div>
                </div>
                <BarList :rows="deptRows" />
            </section>

            <section class="card p-5">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-bold text-ink">อันดับ 10 คน</h2>
                        <p class="text-[13px] text-muted">กดชื่อเพื่อดูรายบุคคลช่วงเดียวกัน</p>
                    </div>
                    <div class="flex flex-wrap gap-1 rounded-xl border border-line bg-white p-1" role="tablist">
                        <button
                            v-for="(m, k) in TOPS"
                            :key="k"
                            type="button"
                            role="tab"
                            :aria-selected="topMetric === k"
                            class="rounded-[9px] px-3 py-1.5 text-sm"
                            :class="topMetric === k ? 'bg-navy-700 font-bold text-white' : 'hover:bg-soft'"
                            @click="topMetric = k"
                        >{{ m.label }}</button>
                    </div>
                </div>
                <BarList :rows="topRows" empty-text="ไม่มีรายการในช่วงนี้" />
            </section>
        </div>
    </div>
</template>
