<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { SINGLE_COLOR } from '@/utils/chartColors';

// แท่งแนวนอนเรียงมาก → น้อย (สีเดียว) ค่ากำกับที่ปลายแท่งทุกแถว
// rows: [{ key, label, value, display, note?, href? }] · href = กดแล้วไปหน้านั้น (เช่น รายบุคคล)
const props = defineProps({
    rows: { type: Array, required: true },
    color: { type: String, default: SINGLE_COLOR },
    emptyText: { type: String, default: 'ไม่มีข้อมูลในช่วงนี้' },
});

const max = computed(() => Math.max(...props.rows.map((r) => r.value), 0));
const width = (v) => (max.value ? `${Math.max((v / max.value) * 100, v > 0 ? 1.5 : 0)}%` : '0%');

// animation: แท่งยืดจากซ้ายไล่ทีละแถว ตอนเปิด และเมื่อรายชื่อชุดใหม่ (เช่น อันดับสาย → OT)
// รายชื่อเดิมแต่ค่าเปลี่ยน (กลุ่มงาน สลับตัวชี้วัด) = ความยาวค่อย ๆ เปลี่ยน + แถวเลื่อนตำแหน่งนุ่ม ๆ
const grown = ref(false);
const stagger = ref(true);
let timer = null;
const grow = () => {
    grown.value = false;
    stagger.value = true;
    clearTimeout(timer);
    requestAnimationFrame(() => requestAnimationFrame(() => (grown.value = true)));
    timer = setTimeout(() => (stagger.value = false), 700 + props.rows.length * 45);
};
const keySet = computed(() => props.rows.map((r) => r.key).sort().join(','));
watch(keySet, grow);
onMounted(grow);
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div v-if="!rows.length" class="grid h-40 place-items-center text-sm text-muted">{{ emptyText }}</div>
    <TransitionGroup v-else tag="ul" class="space-y-1" move-class="transition-transform duration-500 ease-out motion-reduce:transition-none">
        <li v-for="(r, i) in rows" :key="r.key">
            <component
                :is="r.href ? Link : 'div'"
                :href="r.href"
                class="group grid grid-cols-1 items-center gap-x-3 gap-y-1 rounded-lg px-2 py-1.5 sm:grid-cols-[minmax(0,11rem)_1fr]"
                :class="r.href ? 'hover:bg-soft' : ''"
                :title="r.note ? `${r.label} · ${r.display} (${r.note})` : `${r.label} · ${r.display}`"
            >
                <span class="truncate text-sm" :class="r.href ? 'font-semibold text-navy-700 group-hover:underline' : 'text-ink'">{{ r.label }}</span>
                <span class="flex min-w-0 items-center gap-2">
                    <!-- ทุกแถวใช้สเกลเดียวกัน: แท่งอยู่ในช่องกว้างเท่ากัน ค่าอยู่ช่องท้ายกว้างคงที่ -->
                    <span class="min-w-0 flex-1">
                        <span
                            class="block h-4 rounded-r-[4px] group-hover:opacity-85 motion-reduce:transition-none"
                            :class="grown ? 'transition-[width,opacity] duration-700 ease-out' : 'transition-none'"
                            :style="{ width: grown ? width(r.value) : '0%', background: color, transitionDelay: stagger ? `${i * 45}ms` : '0ms' }"
                        />
                    </span>
                    <span class="w-28 shrink-0 whitespace-nowrap text-sm font-semibold tabular-nums text-ink">
                        {{ r.display }}<span v-if="r.note" class="ml-1 text-[13px] font-normal text-muted">{{ r.note }}</span>
                    </span>
                </span>
            </component>
        </li>
    </TransitionGroup>
</template>
