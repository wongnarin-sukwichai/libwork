<script setup>
import { computed, ref } from 'vue';
import { num } from '@/utils/chartColors';
import { useTween } from '@/utils/tween';

// โดนัทสัดส่วน + legend ที่มีตัวเลขครบทุกส่วน (ไม่ต้องชี้เมาส์ก็อ่านค่าได้)
// segments: [{ key, label, value, color }] · ส่วนที่เป็น 0 ไม่วาด แต่ยังอยู่ใน legend
const props = defineProps({
    segments: { type: Array, required: true },
    unit: { type: String, default: '' },
    centerValue: { type: String, default: '' },
    centerLabel: { type: String, default: '' },
    emptyText: { type: String, default: 'ไม่มีข้อมูลในช่วงนี้' },
});

const SIZE = 200;
const R = 78;
const WIDTH = 26;
const GAP = 2; // ช่องว่างสีพื้นระหว่างส่วน
const C = 2 * Math.PI * R;

const total = computed(() => props.segments.reduce((s, x) => s + (Number(x.value) || 0), 0));
const pct = (v) => (total.value ? (v / total.value) * 100 : 0);
const pctText = (v) => `${pct(v) < 10 && pct(v) > 0 ? pct(v).toFixed(1) : Math.round(pct(v))}%`;

// animation: กวาดเป็นวงจาก 12 นาฬิกา (p 0 → 1) + ตัวเลขกลางนับขึ้นไปพร้อมกัน
const sweep = useTween(() => [1], { duration: 900 });
const p = computed(() => sweep.value[0]);

const arcs = computed(() => {
    const shown = props.segments.filter((s) => s.value > 0);
    const gap = shown.length > 1 ? GAP : 0;
    let offset = 0;
    return shown.map((s) => {
        const len = (s.value / total.value) * C * p.value;
        const arc = { ...s, dash: `${Math.max(len - gap, 0)} ${C}`, offset: -offset };
        offset += len;
        return arc;
    });
});

// "35%" / "12.5" → นับจาก 0 ขึ้นไปค่าจริง (คงจำนวนทศนิยมและหน่วยท้ายไว้)
const centerText = computed(() => {
    const m = /^([\d,]*\.?\d+)(.*)$/.exec(props.centerValue);
    if (!m) return props.centerValue;
    const target = Number(m[1].replace(/,/g, ''));
    const decimals = (m[1].split('.')[1] || '').length;
    return `${(target * p.value).toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })}${m[2]}`;
});

// tooltip ตามเมาส์ / โฟกัสคีย์บอร์ด
const box = ref(null);
const hover = ref(null);
const pos = ref({ x: 0, y: 0 });
const move = (e, s) => {
    const r = box.value.getBoundingClientRect();
    hover.value = s;
    pos.value = { x: e.clientX - r.left, y: e.clientY - r.top };
};
const focus = (s) => {
    hover.value = s;
    pos.value = { x: SIZE / 2, y: 24 };
};
</script>

<template>
    <div v-if="!total" class="grid h-[200px] place-items-center text-sm text-muted">{{ emptyText }}</div>
    <div v-else class="flex flex-wrap items-center gap-x-8 gap-y-5">
        <div ref="box" class="relative mx-auto shrink-0 sm:mx-0" :style="{ width: `${SIZE}px`, height: `${SIZE}px` }">
            <svg :viewBox="`0 0 ${SIZE} ${SIZE}`" :width="SIZE" :height="SIZE" role="img" :aria-label="segments.map((s) => `${s.label} ${num(s.value)} ${unit}`).join(', ')">
                <g :transform="`rotate(-90 ${SIZE / 2} ${SIZE / 2})`">
                    <circle
                        v-for="a in arcs"
                        :key="a.key"
                        :cx="SIZE / 2"
                        :cy="SIZE / 2"
                        :r="R"
                        fill="none"
                        :stroke="a.color"
                        :stroke-width="hover?.key === a.key ? WIDTH + 6 : WIDTH"
                        :stroke-dasharray="a.dash"
                        :stroke-dashoffset="a.offset"
                        class="cursor-pointer outline-none transition-[stroke-width] duration-150"
                        tabindex="0"
                        @pointermove="move($event, a)"
                        @pointerleave="hover = null"
                        @focus="focus(a)"
                        @blur="hover = null"
                    />
                </g>
            </svg>
            <div class="pointer-events-none absolute inset-0 grid place-items-center text-center">
                <div>
                    <div class="text-[28px] font-bold leading-none text-ink">{{ centerText }}</div>
                    <div class="mt-1 text-[13px] text-muted">{{ centerLabel }}</div>
                </div>
            </div>
            <div
                v-if="hover"
                class="pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-[calc(100%+12px)] whitespace-nowrap rounded-xl bg-white px-3 py-2 text-sm shadow-[0_10px_28px_rgba(15,30,58,0.18)] ring-1 ring-ink/5"
                :style="{ left: `${pos.x}px`, top: `${pos.y}px` }"
            >
                <div class="font-bold text-ink">{{ num(hover.value) }} {{ unit }} <span class="font-medium text-muted">· {{ pctText(hover.value) }}</span></div>
                <div class="flex items-center gap-1.5 text-[13px] text-muted">
                    <span class="h-0.5 w-3 rounded-full" :style="{ background: hover.color }" />{{ hover.label }}
                </div>
            </div>
        </div>

        <ul class="min-w-[180px] flex-1 space-y-2 text-sm">
            <li
                v-for="s in segments"
                :key="s.key"
                class="flex items-center gap-2.5 rounded-lg px-2 py-1 transition-colors"
                :class="hover?.key === s.key ? 'bg-soft' : ''"
            >
                <span class="size-3 shrink-0 rounded-[3px]" :style="{ background: s.color }" />
                <span class="flex-1 text-ink">{{ s.label }}</span>
                <span class="font-semibold tabular-nums text-ink">{{ num(s.value) }}</span>
                <span class="w-12 text-right tabular-nums text-muted">{{ pctText(s.value) }}</span>
            </li>
            <li class="flex items-center gap-2.5 border-t border-line px-2 pt-2 text-muted">
                <span class="size-3 shrink-0" />
                <span class="flex-1">รวม</span>
                <span class="font-semibold tabular-nums text-ink">{{ num(total) }}</span>
                <span class="w-12 text-right">{{ unit }}</span>
            </li>
        </ul>
    </div>
</template>
