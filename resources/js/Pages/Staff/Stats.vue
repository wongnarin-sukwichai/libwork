<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import DonutChart from '@/Components/charts/DonutChart.vue';
import BarList from '@/Components/charts/BarList.vue';
import MonthColumns from '@/Components/charts/MonthColumns.vue';
import { thaiDate, THAI_MONTHS_SHORT } from '@/utils/thaiDate';
import { STATUS_BARS } from '@/utils/statusTones';
import StatCard from '@/Components/StatCard.vue';
import { LEAVE_COLORS, SINGLE_COLOR, STATUS_COLORS, num } from '@/utils/chartColors';

// สถิติภาพรวมตามปีงบประมาณ · ตัวเลขชุดเดียวกับ API ที่ส่งให้ LibBoard (StatsReport) · ยอดรวมเท่านั้น ไม่มีรายชื่อ
const props = defineProps({ stats: Object, years: Array });

const s = computed(() => props.stats);
const t = computed(() => s.value.totals);
const isCurrent = computed(() => s.value.fiscal_year === props.years[0]);
const changeYear = (fy) => router.get('/staff/stats', { fy }, { preserveScroll: true });
const updated = computed(() => new Date(s.value.generated_at).toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' }));

// ก. วันนี้
const today = computed(() => s.value.today);
// แถบสัดส่วนวันนี้ (ต่างจากการ์ดยอดรวม): มาตรงเวลา / สาย / ลา / ไปราชการ / ยังไม่ลงเวลา รวมกัน = บุคลากรทั้งหมด
const todaySegments = computed(() => [
    { key: 'ontime', label: 'มาตรงเวลา', value: Math.max(0, today.value.present - today.value.late), color: STATUS_BARS.ok },
    { key: 'late', label: 'สาย', value: today.value.late, color: STATUS_BARS.late },
    { key: 'leave', label: 'ลา', value: today.value.leave, color: STATUS_BARS.leave },
    { key: 'duty', label: 'ไปราชการ', value: today.value.duty, color: STATUS_BARS.duty },
    { key: 'none', label: 'ยังไม่ลงเวลา', value: today.value.not_checked_in, color: '#dfe5f0' },
]);
const pctOf = (v) => (today.value.total ? (v / today.value.total) * 100 : 0);

// ยอดรวมปีงบถึงวันนี้
// การ์ดยอดรวม: StatCard (พื้นขาว ขอบเส้น แถบสีซ้าย)
const totalCards = computed(() => (t.value ? [
    { label: 'วันทำการที่ผ่านมา', value: num(t.value.workdays), unit: 'วัน', tone: 'neutral' },
    { label: 'มาปฏิบัติงาน', value: num(t.value.present_days), unit: 'คน-วัน', tone: 'ok' },
    { label: 'สาย', value: num(t.value.late_count), unit: 'ครั้ง', tone: 'late' },
    { label: 'ไม่ลงเวลา', value: num(t.value.absent_days), unit: 'คน-วัน', tone: 'absent' },
    { label: 'ลา', value: num(t.value.leave_total), unit: 'วัน', tone: 'leave' },
    { label: 'ไปราชการ', value: num(t.value.duty_days), unit: 'วัน', tone: 'duty' },
    { label: 'OT', value: num(t.value.ot_hours), unit: 'ชม.', tone: 'ot' },
] : []));
// ช่วงเดือนของยอดรวม เช่น (ต.ค. 69 – ธ.ค. 69)
const monthShort = (iso) => {
    const [y, mo] = iso.split('-').map(Number);
    return `${THAI_MONTHS_SHORT[mo - 1]} ${String(y + 543).slice(-2)}`;
};
const totalRange = computed(() => {
    const a = monthShort(s.value.from);
    const b = monthShort(s.value.to);
    return a === b ? a : `${a} – ${b}`;
});

// ข. วันลาแยกประเภท รายเดือน
const LEAVE_LABELS = { sick: 'ลาป่วย', personal: 'ลากิจ', vacation: 'ลาพักผ่อน', other: 'ลาอื่นๆ' };
const months = computed(() => s.value.months);
const monthLabels = computed(() => months.value.map((m) => {
    const [y, mo] = m.month.split('-').map(Number);
    return `${THAI_MONTHS_SHORT[mo - 1]} ${String(y + 543).slice(-2)}`;
}));
const leaveSeries = computed(() => [
    ...Object.entries(LEAVE_LABELS).map(([k, label]) => ({ key: k, label, color: LEAVE_COLORS[k], values: months.value.map((m) => m.leave_days[k]) })),
    { key: 'duty', label: 'ไปราชการ', color: STATUS_COLORS.duty, values: months.value.map((m) => m.duty_days) },
]);
const leaveEmpty = computed(() => leaveSeries.value.every((x) => x.values.every((v) => !v)));
const leaveDonut = computed(() => (t.value ? Object.entries(LEAVE_LABELS).map(([k, label]) => ({ key: k, label, value: t.value.leave_days[k], color: LEAVE_COLORS[k] })) : []));

// ค. สาย / OT รายเดือน
const trend = ref('late');
const trendSeries = computed(() => (trend.value === 'late'
    ? [{ key: 'late', label: 'สาย (ครั้ง)', color: SINGLE_COLOR, values: months.value.map((m) => m.late_count) }]
    : [{ key: 'ot', label: 'OT (ชม.)', color: SINGLE_COLOR, values: months.value.map((m) => m.ot_hours) }]));

// ง. แยกกลุ่มงาน (เฉลี่ยต่อคน)
const deptMetric = ref('leave_days');
const METRICS = {
    leave_days: { label: 'วันลา', unit: 'วัน/คน' },
    late_count: { label: 'สาย', unit: 'ครั้ง/คน' },
    absent_days: { label: 'ไม่ลงเวลา', unit: 'วัน/คน' },
    ot_hours: { label: 'OT', unit: 'ชม./คน' },
};
const deptRows = computed(() => s.value.departments
    .map((d) => {
        const v = d.per_person[deptMetric.value];
        return { key: d.name, label: d.name, value: v, display: `${v.toFixed(1)} ${METRICS[deptMetric.value].unit}`, note: `${d.people} คน` };
    })
    .sort((a, b) => b.value - a.value));

// จ. จำนวนบุคลากร
const TYPE_COLORS = ['#2c4a83', '#2a78d6', '#1baf7a', '#eda100', '#eb6834', '#8a97b5', '#c62828'];
const typeSegments = computed(() => s.value.headcount.by_type.map((x, i) => ({ key: x.name, label: x.name, value: x.count, color: TYPE_COLORS[i % TYPE_COLORS.length] })));

const tabCls = (on) => (on ? 'bg-navy-700 font-bold text-white' : 'hover:bg-soft');
</script>

<template>
    <Head title="สถิติ" />
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-[26px] font-bold">สถิติ</h1>
                <p class="text-[15px] text-muted">
                    ปีงบประมาณ {{ s.fiscal_year }} ({{ thaiDate(s.from, { short: true }) }} – {{ thaiDate(s.to, { short: true }) }}) · ยอดรวมทุกคน ·
                    ตัวเลขชุดเดียวกับที่ส่งให้ระบบอื่นผ่าน API · อัปเดตทุก 5 นาที (ล่าสุด {{ updated }} น.)
                </p>
            </div>
            <div>
                <label for="fy" class="sr-only">ปีงบประมาณ</label>
                <select id="fy" class="input w-auto" :value="s.fiscal_year" @change="changeYear($event.target.value)">
                    <option v-for="y in years" :key="y" :value="y">ปีงบ {{ y }}</option>
                </select>
            </div>
        </div>

        <!-- ก. วันนี้ (เฉพาะปีงบปัจจุบัน) -->
        <section v-if="isCurrent" class="card p-5">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 class="font-bold">วันนี้</h2>
                    <p class="text-[13px] text-muted">{{ thaiDate(today.date, { weekday: true }) }} · ข้อมูล ณ {{ updated }} น.</p>
                </div>
                <div v-if="today.workday" class="text-right">
                    <span class="text-sm text-muted">มาแล้ว</span>
                    <span class="ml-1.5 text-3xl font-bold text-ink">{{ today.present }}</span>
                    <span class="text-lg font-medium text-muted"> / {{ today.total }} คน</span>
                </div>
            </div>
            <p v-if="!today.workday" class="mt-3 text-muted">วันนี้เป็นวันหยุด · มีผู้ลง OT {{ today.ot }} คน</p>
            <template v-else>
                <!-- แถบสัดส่วน: ช่องว่างสีเทา = ยังไม่ลงเวลา -->
                <div class="mt-3 flex h-4 overflow-hidden rounded-full bg-[#dfe5f0]" role="img" :aria-label="todaySegments.map((x) => `${x.label} ${x.value} คน`).join(', ')">
                    <div
                        v-for="x in todaySegments.filter((x) => x.key !== 'none' && x.value)"
                        :key="x.key"
                        class="h-full border-r-2 border-white transition-all duration-700 last:border-r-0"
                        :style="{ width: `${pctOf(x.value)}%`, background: x.color }"
                    />
                </div>
                <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1.5 text-sm">
                    <span v-for="x in todaySegments" :key="x.key" class="flex items-center gap-1.5 text-muted">
                        <span class="inline-block size-2.5 rounded-full" :class="x.key === 'none' ? 'border border-navy-300' : ''" :style="{ background: x.color }" />
                        {{ x.label }} <b class="text-ink">{{ x.value }}</b>
                    </span>
                    <span class="ml-auto text-muted">ลง OT <b class="text-ink">{{ today.ot }}</b> คน</span>
                </div>
            </template>
        </section>

        <template v-if="t">
            <section class="space-y-2">
                <h2 class="font-bold">ยอดรวมปีงบ {{ s.fiscal_year }} ถึง{{ isCurrent ? 'วันนี้' : 'สิ้นปีงบ' }} <span class="font-medium text-muted">({{ totalRange }})</span></h2>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-7">
                    <StatCard v-for="c in totalCards" :key="c.label" :label="c.label" :value="c.value" :unit="c.unit" :tone="c.tone" />
                </div>
            </section>

            <!-- ข. วันลารายเดือน -->
            <div class="grid gap-4 xl:grid-cols-3">
                <section class="card p-5 xl:col-span-2">
                    <h2 class="font-bold text-ink">วันลาและไปราชการ รายเดือน</h2>
                    <p class="mb-4 text-[13px] text-muted">รวมทุกคน หน่วยวัน · ครึ่งวัน = 0.5</p>
                    <div v-if="leaveEmpty" class="grid h-40 place-items-center text-sm text-muted">ยังไม่มีวันลาหรือไปราชการในปีงบนี้</div>
                    <template v-else>
                        <MonthColumns :labels="monthLabels" :series="leaveSeries" unit="วัน" grouped :height="260" />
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
                                    <tr v-for="x in leaveSeries" :key="x.key" class="border-b border-soft">
                                        <td class="px-2 py-1.5 whitespace-nowrap text-ink"><span class="mr-1.5 inline-block size-2.5 rounded-[3px]" :style="{ background: x.color }" />{{ x.label }}</td>
                                        <td v-for="(v, i) in x.values" :key="i" class="px-2 py-1.5 text-center tabular-nums" :class="v ? 'text-ink' : 'text-navy-300'">{{ v ? num(v) : '–' }}</td>
                                        <td class="px-2 py-1.5 text-center font-semibold tabular-nums text-ink">{{ num(x.values.reduce((a, b) => a + b, 0)) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>
                </section>
                <section class="card p-5">
                    <h2 class="font-bold text-ink">วันลาแยกประเภท</h2>
                    <p class="mb-4 text-[13px] text-muted">ทั้งปีงบ · ไม่รวมไปราชการ</p>
                    <DonutChart :segments="leaveDonut" unit="วัน" :center-value="num(t.leave_total)" center-label="วันลารวม" empty-text="ยังไม่มีวันลาในปีงบนี้" />
                </section>
            </div>

            <!-- ค. สาย / OT รายเดือน -->
            <section class="card p-5">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-bold text-ink">{{ trend === 'late' ? 'มาสายรายเดือน' : 'OT รายเดือน' }}</h2>
                        <p class="text-[13px] text-muted">รวมทุกคน · หน่วย {{ trend === 'late' ? 'ครั้ง' : 'ชั่วโมง' }}</p>
                    </div>
                    <div class="flex gap-1 rounded-xl border border-line bg-white p-1" role="tablist">
                        <button type="button" role="tab" :aria-selected="trend === 'late'" class="rounded-[9px] px-3 py-1.5 text-sm" :class="tabCls(trend === 'late')" @click="trend = 'late'">สาย</button>
                        <button type="button" role="tab" :aria-selected="trend === 'ot'" class="rounded-[9px] px-3 py-1.5 text-sm" :class="tabCls(trend === 'ot')" @click="trend = 'ot'">OT</button>
                    </div>
                </div>
                <MonthColumns :labels="monthLabels" :series="trendSeries" :unit="trend === 'late' ? 'ครั้ง' : 'ชม.'" />
            </section>

        </template>

        <!-- ง. เทียบกลุ่มงาน + จ. บุคลากรแยกตามประเภท (แถวเดียวกัน) -->
        <div class="grid gap-4 xl:grid-cols-2">
            <section v-if="t" class="card p-5">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-bold text-ink">เทียบกลุ่มงาน</h2>
                        <p class="text-[13px] text-muted">{{ METRICS[deptMetric].label }} เฉลี่ยต่อคน ทั้งปีงบ · เรียงมากไปน้อย</p>
                    </div>
                    <div class="flex flex-wrap gap-1 rounded-xl border border-line bg-white p-1" role="tablist">
                        <button
                            v-for="(m, k) in METRICS"
                            :key="k"
                            type="button"
                            role="tab"
                            :aria-selected="deptMetric === k"
                            class="rounded-[9px] px-3 py-1.5 text-sm"
                            :class="tabCls(deptMetric === k)"
                            @click="deptMetric = k"
                        >{{ m.label }}</button>
                    </div>
                </div>
                <BarList :rows="deptRows" />
            </section>
            <section class="card p-5">
                <h2 class="font-bold text-ink">บุคลากรแยกตามประเภท</h2>
                <p class="mb-4 text-[13px] text-muted">ที่ทำงานอยู่วันนี้ · รวม {{ s.headcount.total }} คน</p>
                <DonutChart :segments="typeSegments" unit="คน" :center-value="String(s.headcount.total)" center-label="คน" />
            </section>
        </div>
    </div>
</template>
