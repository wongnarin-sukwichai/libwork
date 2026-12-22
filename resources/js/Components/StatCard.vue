<script setup>
import { STATUS_BARS } from '@/utils/statusTones';

// การ์ดตัวเลขสรุป: พื้นขาว ขอบเส้น + แถบสีซ้ายตามสถานะ (ใช้ในหน้ารายวัน สรุปภาพรวม สถิติ)
// เคยลองแบบกระจก (glassmorphism) แล้ว ผู้ใช้ไม่เอา (22 ธ.ค. 69)
defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], required: true },
    unit: { type: String, default: '' },
    tone: { type: String, default: 'neutral' },
    big: Boolean,
});
</script>

<template>
    <div class="rounded-[14px] border border-l-4 border-line bg-white px-3.5 py-3" :style="{ borderLeftColor: STATUS_BARS[tone] ?? STATUS_BARS.neutral }">
        <div class="text-[13px] text-muted">{{ label }}</div>
        <div class="font-bold text-ink" :class="big ? 'text-2xl' : 'text-xl'">
            {{ value }}<span v-if="unit" class="ml-1 text-sm font-medium text-muted">{{ unit }}</span>
        </div>
    </div>
</template>
