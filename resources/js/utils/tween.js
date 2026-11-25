import { onBeforeUnmount, ref, watch } from 'vue';

// animation ของกราฟ SVG: ค่อย ๆ เปลี่ยนชุดตัวเลขจากค่าที่แสดงอยู่ไปค่าใหม่ (requestAnimationFrame)
// ครั้งแรกเริ่มจาก 0 (แท่งโตขึ้นจากฐาน) · เครื่องที่ตั้งลดการเคลื่อนไหว (prefers-reduced-motion) = เปลี่ยนทันที

export const reducedMotion = () => typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

const easeOutCubic = (t) => 1 - (1 - t) ** 3;

/**
 * @param source () => number[]  ค่าเป้าหมาย
 * @param options.duration  ms ต่อค่า
 * @param options.delay     (index) => ms หน่วงก่อนเริ่ม (ไล่กันทีละแท่ง)
 * @param options.from      ค่าเริ่มต้นครั้งแรก (ค่าปริยาย 0)
 * @returns ref<number[]> ค่าที่ใช้วาด
 */
export function useTween(source, { duration = 700, delay = () => 0, from = 0 } = {}) {
    const target = source();
    const shown = ref(reducedMotion() ? [...target] : target.map(() => from));
    let frame = null;

    const run = (to) => {
        cancelAnimationFrame(frame);
        if (reducedMotion()) {
            shown.value = [...to];
            return;
        }
        const start = to.map((_, i) => shown.value[i] ?? 0);
        const t0 = performance.now();
        const total = Math.max(0, ...to.map((_, i) => delay(i))) + duration;
        const step = (now) => {
            const el = now - t0;
            shown.value = to.map((v, i) => {
                const p = Math.min(Math.max((el - delay(i)) / duration, 0), 1);
                return start[i] + (v - start[i]) * easeOutCubic(p);
            });
            if (el < total) frame = requestAnimationFrame(step);
        };
        frame = requestAnimationFrame(step);
    };

    watch(source, run, { deep: true });
    if (!reducedMotion()) run(target);
    onBeforeUnmount(() => cancelAnimationFrame(frame));
    return shown;
}
