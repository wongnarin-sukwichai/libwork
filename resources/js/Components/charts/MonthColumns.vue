<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { GRID_COLOR, niceTicks, num } from '@/utils/chartColors';
import { useTween } from '@/utils/tween';

// แท่งแนวตั้งรายเดือน: หลายชุดซ้อนกัน (stacked) หรือชุดเดียว · แกน y เดียว
// labels: ['ต.ค. 69', …] · series: [{ key, label, color, values: [] , format? }]
// ชี้เมาส์ที่เดือนใด tooltip แสดงทุกชุดของเดือนนั้น · ค่ารวมพิมพ์บนหัวแท่ง
const props = defineProps({
    labels: { type: Array, required: true },
    series: { type: Array, required: true },
    unit: { type: String, default: '' },
    height: { type: Number, default: 260 },
    grouped: { type: Boolean, default: false }, // true = แท่งของแต่ละชุดวางเรียงกัน (เทียบชุดเดียวกันข้ามเดือน) แทนการซ้อน
});

const PAD = { top: 22, right: 8, bottom: 28, left: 44 };
const GAP = 2;

const box = ref(null);
const width = ref(640);
let ro = null;
onMounted(() => {
    ro = new ResizeObserver(([e]) => (width.value = Math.max(e.contentRect.width, 280)));
    ro.observe(box.value);
});
onBeforeUnmount(() => ro?.disconnect());

const fmt = (s, v) => (s.format ? s.format(v) : num(v));
const totals = computed(() => props.labels.map((_, i) => props.series.reduce((sum, s) => sum + (s.values[i] || 0), 0)));
const ticks = computed(() => niceTicks(props.grouped
    ? Math.max(...props.series.flatMap((s) => s.values), 0)
    : Math.max(...totals.value, 0)));
const top = computed(() => ticks.value[ticks.value.length - 1] || 1);
const plotW = computed(() => width.value - PAD.left - PAD.right);
const plotH = computed(() => props.height - PAD.top - PAD.bottom);
const band = computed(() => plotW.value / props.labels.length);
const barW = computed(() => Math.min(24, band.value * 0.6));
const y = (v) => PAD.top + plotH.value - (v / top.value) * plotH.value;
const cx = (i) => PAD.left + band.value * (i + 0.5);

// มุมมนเฉพาะปลายบนของแท่ง (ฐานเหลี่ยม)
const roundTop = (x, yTop, w, h) => {
    const r = Math.min(4, h, w / 2);
    return `M${x},${yTop + h}V${yTop + r}Q${x},${yTop} ${x + r},${yTop}H${x + w - r}Q${x + w},${yTop} ${x + w},${yTop + r}V${yTop + h}Z`;
};

// แบบวางเรียงกัน (grouped): แต่ละเดือนมีแท่งของทุกชุดเรียงตามลำดับเดิมเสมอ (ชุดที่เป็น 0 เว้นที่ไว้ ไม่เลื่อน)
const groupBarW = computed(() => {
    const n = props.series.length;
    return Math.max(Math.min(24, (band.value * 0.8 - (n - 1) * GAP) / n), 3);
});
const groupX = (i, j) => cx(i) - (props.series.length * groupBarW.value + (props.series.length - 1) * GAP) / 2 + j * (groupBarW.value + GAP);
const showCaps = computed(() => groupBarW.value >= 16);

// animation: ค่อย ๆ เปลี่ยนความสูง (เป็นสัดส่วนของแกน 0–1 ให้สลับปุ่มที่สเกลต่างกันแล้วยังนุ่ม)
// ครั้งแรกโตขึ้นจากฐาน ไล่ทีละเดือน · index = ชุด × จำนวนเดือน + เดือน
const STAGGER = 45;
const anim = useTween(
    () => props.series.flatMap((s) => props.labels.map((_, i) => (s.values[i] || 0) / top.value)),
    { duration: 650, delay: (k) => (k % props.labels.length) * STAGGER },
);
const a = (j, i) => (anim.value[j * props.labels.length + i] ?? 0) * top.value;

const columns = computed(() =>
    props.labels.map((label, i) => {
        if (props.grouped) {
            const bars = props.series.map((s, j) => {
                const v = s.values[i] || 0;
                const av = a(j, i);
                const x = groupX(i, j);
                return { key: s.key, color: s.color, v, av, x, d: v > 0 && av > 0 ? roundTop(x, y(av), groupBarW.value, y(0) - y(av)) : null };
            });
            return { label, i, parts: bars.filter((b) => b.d), bars, total: totals.value[i] };
        }
        let base = 0;
        const parts = [];
        const shown = props.series.map((s, j) => ({ ...s, j })).filter((s) => s.values[i] > 0);
        shown.forEach((s, j) => {
            const v = a(s.j, i);
            const y0 = y(base);
            const y1 = y(base + v);
            const isTop = j === shown.length - 1;
            const h = Math.max(y0 - y1 - (isTop ? 0 : GAP), 0.5);
            const x = cx(i) - barW.value / 2;
            parts.push({ key: s.key, color: s.color, d: isTop ? roundTop(x, y1, barW.value, h) : `M${x},${y1 + GAP}h${barW.value}v${Math.max(y0 - y1 - GAP, 0.5)}h${-barW.value}Z` });
            base += v;
        });
        return { label, i, parts, total: totals.value[i], atop: base };
    }),
);

// แสดงตัวเลขบนหัวแท่งเมื่อมีที่พอ (แท่งไม่เบียดกัน)
const showTotals = computed(() => band.value >= 34);
// ป้ายเดือนเว้นบางเดือนถ้าแคบ
const labelEvery = computed(() => Math.ceil(46 / band.value));

const hover = ref(null);
const move = (e) => {
    const r = box.value.getBoundingClientRect();
    const i = Math.floor((e.clientX - r.left - PAD.left) / band.value);
    hover.value = i >= 0 && i < props.labels.length ? i : null;
};
const tipLeft = computed(() => {
    if (hover.value === null) return 0;
    return Math.min(Math.max(cx(hover.value), 90), width.value - 90);
});
</script>

<template>
    <div class="space-y-3">
        <ul v-if="series.length > 1" class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-ink">
            <li v-for="s in series" :key="s.key" class="flex items-center gap-1.5">
                <span class="size-3 rounded-[3px]" :style="{ background: s.color }" />{{ s.label }}
            </li>
        </ul>
        <div ref="box" class="relative" @pointermove="move" @pointerleave="hover = null">
            <svg :width="width" :height="height" class="block" role="img" :aria-label="`กราฟรายเดือน ${series.map((s) => s.label).join(' ')}`">
                <g>
                    <template v-for="t in ticks" :key="t">
                        <line :x1="PAD.left" :x2="width - PAD.right" :y1="y(t)" :y2="y(t)" :stroke="GRID_COLOR" stroke-width="1" />
                        <text :x="PAD.left - 8" :y="y(t)" dy="0.32em" text-anchor="end" class="fill-muted text-[12px] tabular-nums">{{ num(t) }}</text>
                    </template>
                </g>
                <rect
                    v-if="hover !== null"
                    :x="PAD.left + band * hover"
                    :y="PAD.top"
                    :width="band"
                    :height="plotH"
                    class="fill-soft"
                />
                <g v-for="c in columns" :key="c.i">
                    <path v-for="p in c.parts" :key="p.key" :d="p.d" :fill="p.color" />
                    <template v-if="grouped && showCaps">
                        <text
                            v-for="b in c.bars.filter((b) => b.v > 0)"
                            :key="`cap-${b.key}`"
                            :x="b.x + groupBarW / 2"
                            :y="y(b.av) - 5"
                            text-anchor="middle"
                            class="fill-ink text-[11px] font-semibold tabular-nums"
                        >{{ num(b.v) }}</text>
                    </template>
                    <text
                        v-if="!grouped && showTotals && c.total > 0"
                        :x="cx(c.i)"
                        :y="y(c.atop) - 6"
                        text-anchor="middle"
                        class="fill-ink text-[12px] font-semibold tabular-nums"
                    >{{ fmt(series.length === 1 ? series[0] : {}, c.total) }}</text>
                    <text
                        v-if="c.i % labelEvery === 0"
                        :x="cx(c.i)"
                        :y="height - 8"
                        text-anchor="middle"
                        class="fill-muted text-[12px]"
                    >{{ c.label }}</text>
                </g>
            </svg>
            <div
                v-if="hover !== null"
                class="pointer-events-none absolute top-0 z-10 -translate-x-1/2 whitespace-nowrap rounded-xl bg-white px-3 py-2 text-sm shadow-[0_10px_28px_rgba(15,30,58,0.18)] ring-1 ring-ink/5"
                :style="{ left: `${tipLeft}px` }"
            >
                <div class="mb-1 font-semibold text-ink">{{ labels[hover] }}</div>
                <div v-for="s in grouped ? series : [...series].reverse()" :key="s.key" class="flex items-center gap-2 text-[13px]">
                    <span class="h-0.5 w-3 rounded-full" :style="{ background: s.color }" />
                    <span class="font-bold tabular-nums text-ink">{{ fmt(s, s.values[hover] || 0) }}</span>
                    <span class="text-muted">{{ s.label }}</span>
                </div>
                <div v-if="series.length > 1 && !grouped" class="mt-1 border-t border-line pt-1 text-[13px] text-muted">
                    รวม <span class="font-bold text-ink">{{ num(totals[hover]) }}</span> {{ unit }}
                </div>
            </div>
        </div>
    </div>
</template>
