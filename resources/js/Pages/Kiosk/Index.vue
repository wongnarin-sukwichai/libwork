<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import { url } from '@/utils/url';
import { useKiosk } from './useKiosk';
import { THAI_DAYS, THAI_MONTHS } from '@/utils/thaiDate';

// จอลงเวลากลาง (แบบ C3): แถบหัวน้ำเงิน พื้นขาว เข้า = น้ำเงิน ออก = เหลือง การ์ดล่าสุดขาว
// เลือกเข้า/ออกแล้วค้างไว้ คนถัดไปกรอกรหัสแล้วกด Enter ได้เลย (ตกลงกับผู้ใช้ 2026-12-28)
// ===== ปรับความจางของพื้นหลังที่นี่ (แก้แล้วต้อง npm run build) =====
// in / out = ความเข้มตอนลงเวลาเข้า / ออก (0 = ขาวล้วน, เลขมาก = สีเข้มขึ้น) · width = สีกินพื้นที่จากขอบขวากี่ % ของจอ
const BG = { in: 7, out: 4, width: 50 };
const bgStyle = (rgb, strength) => ({ background: `linear-gradient(to left, rgb(${rgb} / ${strength}%), transparent ${BG.width}%)` });

const props = defineProps({
    enabled: Boolean,
    authUrl: { type: String, default: null },
});

const k = useKiosk();

// ---------- นาฬิกา ----------
const pad = (n) => String(n).padStart(2, '0');
const clockHm = computed(() => `${pad(k.now.value.getHours())}:${pad(k.now.value.getMinutes())}`);
const clockS = computed(() => pad(k.now.value.getSeconds()));
const dateText = computed(() => {
    const d = k.now.value;
    return `วัน${THAI_DAYS[d.getDay()]}ที่ ${d.getDate()} ${THAI_MONTHS[d.getMonth()]} ${d.getFullYear() + 543}`;
});

const statusInfo = computed(() => ({
    ok: { dot: 'bg-emerald-400', title: 'พร้อมใช้งาน', desc: k.device.value },
    auth: { dot: 'bg-yellow-400', title: 'ยังไม่ได้เข้าสู่ระบบอินเทอร์เน็ต', desc: 'ลงเวลาได้ตามปกติ' },
    offline: { dot: 'bg-orange-400', title: 'ออฟไลน์', desc: `ลงเวลาได้ · ข้อมูลรอส่ง ${k.queue.value.length} รายการ` },
})[k.status.value]);

// ---------- กล้อง ----------
const video = ref(null);
const cameraReady = ref(false);
let stream = null;
async function startCamera() {
    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { width: 640, height: 480, facingMode: 'user' }, audio: false });
        video.value.srcObject = stream;
        cameraReady.value = true;
    } catch {
        cameraReady.value = false;
    }
}
function capture() {
    if (!cameraReady.value || !video.value?.videoWidth) return null;
    const w = 480;
    const h = Math.round((video.value.videoHeight / video.value.videoWidth) * w);
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    canvas.getContext('2d').drawImage(video.value, 0, 0, w, h);
    return canvas.toDataURL('image/jpeg', 0.7);
}
onMounted(() => k.token.value && startCamera());
watch(k.token, (t) => t && nextTick(startCamera));
onBeforeUnmount(() => stream?.getTracks().forEach((t) => t.stop()));

// ---------- ลงเวลา ----------
const code = ref('');
const codeInput = ref(null);
const busy = ref(false);
const result = ref(null);
let resultTimer;
const focusCode = () => nextTick(() => codeInput.value?.focus());

const canPunch = computed(() => props.enabled && k.enabled.value);

// ---------- เข้า/ออก ที่ค้างอยู่ ----------
const ACTIONS = [
    { key: 'in', type: 'normal', label: 'ลงเวลาเข้า', out: false },
    { key: 'out', type: 'normal', label: 'ลงเวลาออก', out: true },
    { key: 'ot_in', type: 'ot', label: 'เข้า OT', out: false },
    { key: 'ot_out', type: 'ot', label: 'ออก OT', out: true },
];
const actions = computed(() => ACTIONS.filter((a) => k.mode.value === 'both' || a.type === k.mode.value));
const selected = ref(actions.value[0].key);
const current = computed(() => actions.value.find((a) => a.key === selected.value) ?? actions.value[0]);
// ปุ่มที่เลือก = สีเต็ม · ปุ่มที่ไม่ได้เลือก = สีจางของตัวเอง
const tone = (a, on) => {
    if (a.out) return on ? 'bg-sun-500 text-black shadow-sun' : 'bg-[#FFF6D6] text-[#6B4E00] hover:bg-[#FFEFBF]';
    return on ? 'bg-navy-700 text-white shadow-card' : 'bg-[#E8EEF9] text-navy-700 hover:bg-[#DCE5F6]';
};
const punchPanel = ref(null);
function select(key) {
    const changed = key !== current.value.key;
    selected.value = key;
    result.value = null;
    focusCode();
    // fade ปุ่ม + ช่องรหัสให้เห็นชัดว่าเปลี่ยนแล้ว (แบบเดียวกับเปลี่ยนเมนู) · ระหว่าง fade พิมพ์รหัสได้ตามปกติ
    if (changed && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        punchPanel.value?.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 450, easing: 'ease-out' });
    }
}
// กลับเป็น "เข้า" เมื่อขึ้นวันใหม่ หรือ admin เปลี่ยนแบบของเครื่อง (เปิดหน้าใหม่เริ่มที่ "เข้า" อยู่แล้ว)
watch([() => k.now.value.toDateString(), k.mode], () => (selected.value = actions.value[0].key));

async function doPunch() {
    if (busy.value || !canPunch.value) return;
    clearTimeout(resultTimer);
    const employeeCode = code.value.trim();
    const action = current.value;
    if (!employeeCode) {
        result.value = { ok: false, message: 'กรุณากรอกรหัสบุคลากร' };
    } else {
        busy.value = true;
        code.value = ''; // ล้างทันที คนถัดไปพิมพ์ต่อได้ระหว่างรอผล
        try {
            const r = await k.punch(employeeCode, action.key, capture());
            result.value = r.queued ? { ...r, message: `${action.label} · ${r.message}` } : r;
        } finally {
            busy.value = false;
        }
    }
    focusCode();
    resultTimer = setTimeout(() => (result.value = null), 6000);
}

// ---------- ลงทะเบียนเครื่อง ----------
const setupCode = ref('');
const setupError = ref('');
const setupBusy = ref(false);
async function registerDevice() {
    setupError.value = '';
    setupBusy.value = true;
    try {
        await k.register(setupCode.value.trim());
    } catch (e) {
        setupError.value = e.message;
    } finally {
        setupBusy.value = false;
    }
}
</script>

<template>
    <Head title="จอลงเวลา" />
    <div class="relative isolate flex min-h-screen flex-col bg-white text-ink">
        <!-- พื้นหลังไล่สีจางจากขวาไปซ้ายตามปุ่มที่เลือก ปรับความจางที่ BG ด้านบน (2 ชั้นสลับ opacity เพราะ gradient ทำ transition ตรง ๆ ไม่ได้) -->
        <template v-if="k.token.value">
            <div class="absolute inset-0 -z-10 transition-opacity duration-500 motion-reduce:transition-none" :style="bgStyle('47 111 222', BG.in)" :class="current.out ? 'opacity-0' : 'opacity-100'" aria-hidden="true" />
            <div class="absolute inset-0 -z-10 transition-opacity duration-500 motion-reduce:transition-none" :style="bgStyle('245 183 0', BG.out)" :class="current.out ? 'opacity-100' : 'opacity-0'" aria-hidden="true" />
        </template>
        <header class="flex flex-wrap items-center justify-between gap-3 bg-navy-700 px-6 py-4 text-white shadow-[0_4px_16px_rgba(15,30,58,0.18)] lg:px-10">
            <div class="flex items-center gap-3.5">
                <img :src="url('/img/logos/library.png')" alt="MSU Library" class="h-12 w-auto">
                <div class="border-l border-white/25 pl-3.5">
                    <div class="text-[21px] font-bold">{{ k.token.value && k.mode.value === 'ot' ? 'เครื่องลงเวลา OT' : 'ระบบลงเวลาปฏิบัติงาน' }}</div>
                    <div class="text-sm text-navy-300">{{ $page.props.app.org }}</div>
                </div>
            </div>
            <div v-if="k.token.value" class="flex flex-wrap items-center gap-2.5">
                <div class="flex min-h-11 items-center gap-2.5 rounded-xl bg-white/12 px-4 text-[15px]">
                    <span class="h-3 w-3 shrink-0 rounded-full" :class="statusInfo.dot" />
                    <span><b>{{ statusInfo.title }}</b> · {{ statusInfo.desc }}</span>
                </div>
                <a v-if="k.status.value === 'auth' && props.authUrl" :href="props.authUrl" target="_blank" rel="noopener" class="flex h-11 items-center rounded-xl bg-sun-500 px-4 font-bold text-black">กดเพื่อเข้าสู่ระบบอินเทอร์เน็ต</a>
            </div>
        </header>

        <!-- ยังไม่ลงทะเบียนเครื่อง -->
        <div v-if="!k.token.value" class="flex flex-1 items-center justify-center p-6">
            <form class="card w-full max-w-md space-y-4 p-7" @submit.prevent="registerDevice">
                <h1 class="text-2xl font-bold">ลงทะเบียนเครื่องจอกลาง</h1>
                <p class="text-muted">ให้ผู้ดูแลระบบเพิ่มเครื่องที่ ตั้งค่า › เครื่อง kiosk แล้วนำรหัสลงทะเบียนมากรอกที่นี่ (ทำครั้งเดียวต่อเครื่อง)</p>
                <div>
                    <label for="setup" class="label">รหัสลงทะเบียน</label>
                    <input id="setup" v-model="setupCode" class="input h-14 text-center text-2xl uppercase tracking-[0.3em]" placeholder="XXXX-XXXX" required autocomplete="off">
                </div>
                <p v-if="setupError" role="alert" class="rounded-xl bg-red-50 px-4 py-3 text-red-800">{{ setupError }}</p>
                <button type="submit" class="btn-navy h-12 w-full" :disabled="setupBusy">ลงทะเบียน</button>
            </form>
        </div>

        <template v-else>
            <main @click="focusCode" class="grid flex-1 gap-9 px-6 py-5 lg:grid-cols-[minmax(0,600px)_minmax(0,1fr)] lg:px-10">
                <div class="flex flex-col gap-4">
                    <div class="relative flex h-[420px] items-center justify-center overflow-hidden rounded-[20px] border border-line bg-soft">
                        <video ref="video" autoplay muted playsinline class="absolute inset-0 h-full w-full -scale-x-100 object-cover" :class="{ hidden: !cameraReady }" />
                        <div class="relative h-[280px] w-[220px] rounded-[50%] border-[3px] border-dashed border-navy-400/80" />
                        <div class="absolute left-4 top-4 flex items-center gap-2 rounded-full border border-line bg-white px-3 py-1.5 text-sm">
                            <span class="h-2 w-2 rounded-full" :class="cameraReady ? 'bg-red-600' : 'bg-navy-400'" />{{ cameraReady ? 'กล้องพร้อม' : 'ไม่พบกล้อง · ลงเวลาได้แต่ไม่มีรูป' }}
                        </div>
                        <div class="absolute bottom-4 rounded-full bg-white/85 px-3 py-1 text-[15px] text-muted">กรุณาให้ใบหน้าอยู่ในกรอบ</div>
                    </div>

                    <Transition
                        enter-active-class="transition duration-300 motion-reduce:transition-none"
                        enter-from-class="opacity-0 translate-y-1"
                        leave-active-class="transition duration-300 motion-reduce:transition-none"
                        leave-to-class="opacity-0"
                    >
                        <div
                            v-if="result"
                            role="status"
                            class="flex items-center gap-3.5 rounded-2xl px-5 py-4"
                            :class="result.ok ? (result.queued ? 'bg-orange-50 text-orange-900' : 'bg-green-50 text-green-900') : 'bg-red-50 text-red-900'"
                        >
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10" />
                                <path v-if="result.ok" d="M7 12.5l3.2 3L17 9" />
                                <path v-else d="M15 9l-6 6M9 9l6 6" />
                            </svg>
                            <div>
                                <div class="text-lg font-bold"><span v-if="result.name">{{ result.name }} — </span>{{ result.message }}</div>
                                <div v-if="result.detail" class="text-sm">{{ result.detail }}</div>
                            </div>
                        </div>
                    </Transition>
                </div>

                <div class="flex flex-col gap-[18px]">
                    <div>
                        <div class="text-xl text-muted">{{ dateText }}</div>
                        <div class="text-[96px] font-bold leading-[1.05] tracking-wide" aria-live="off">{{ clockHm }}<span class="text-sun-500">:{{ clockS }}</span></div>
                        <div v-if="k.today.value" class="text-muted">{{ k.today.value }}</div>
                    </div>
                    <p v-if="k.mode.value === 'normal' && !k.workday.value" class="rounded-xl bg-orange-50 px-4 py-3 text-lg font-bold text-orange-900">วันนี้วันหยุด กรุณาใช้เครื่องลงเวลา OT</p>
                    <div ref="punchPanel" class="flex flex-col gap-[18px]">
                        <div class="grid grid-cols-2 gap-3" role="group" aria-label="เลือกประเภทการลงเวลา">
                            <button
                                v-for="a in actions"
                                :key="a.key"
                                type="button"
                                class="rounded-[14px] text-2xl font-bold disabled:opacity-60"
                                :class="[actions.length > 2 ? 'h-[60px]' : 'h-[76px]', tone(a, a.key === current.key)]"
                                :aria-pressed="a.key === current.key"
                                :disabled="busy || !canPunch"
                                @click="select(a.key)"
                            >{{ a.label }}</button>
                        </div>
                        <form class="flex flex-col gap-2" @submit.prevent="doPunch">
                            <label for="code" class="text-base text-muted">รหัสบุคลากร</label>
                            <input
                                id="code"
                                ref="codeInput"
                                v-model="code"
                                inputmode="numeric"
                                autocomplete="off"
                                autofocus
                                class="h-[76px] rounded-[14px] border-4 bg-white px-5 text-[36px] tracking-[0.15em] text-ink outline-none focus:ring-4"
                                :class="current.out ? 'border-sun-500 focus:ring-sun-500/25' : 'border-navy-700 focus:ring-navy-700/15'"
                            >
                        </form>
                    </div>
                    <p v-if="!canPunch" class="rounded-xl bg-red-50 px-4 py-3 text-red-800">ปิดการลงเวลาที่จอกลางชั่วคราว</p>
                    <p v-else class="text-sm text-muted">กรอกรหัสแล้วกด Enter ระบบจะถ่ายรูปอัตโนมัติ</p>
                </div>
            </main>

            <footer class="flex flex-wrap items-center gap-3 px-6 pb-6 lg:px-10">
                <div class="rounded-full bg-navy-700 px-3.5 py-1 text-sm font-bold text-white">ล่าสุด</div>
                <div v-for="(r, i) in k.recent.value" :key="i" class="flex items-center gap-2.5 rounded-xl border border-line bg-white px-3.5 py-2 text-[#1F2933]">
                    <div class="flex h-8 w-8 items-center justify-center rounded-full bg-sun-500 text-sm font-bold text-black">{{ r.initials }}</div>
                    <div class="text-sm leading-tight"><div>{{ r.name }}</div><div class="text-[#52606D]">{{ r.text }}</div></div>
                </div>
            </footer>
        </template>
    </div>
</template>
