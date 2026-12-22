<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';

// แท็บ API token: token สำหรับให้ระบบอื่น (LibBoard) ดึงสถิติภาพรวม · ยอดรวมเท่านั้น ไม่มีชื่อ/รูป
const props = defineProps({ api: Object });

const when = (iso) => (iso ? new Date(iso).toLocaleString('th-TH', { dateStyle: 'medium', timeStyle: 'short' }) : '—');

const generate = () => {
    const msg = props.api.exists
        ? 'สร้าง token ใหม่? token เดิมจะใช้ไม่ได้ทันที ต้องนำ token ใหม่ไปใส่ในระบบที่ดึงข้อมูล'
        : 'สร้าง token สำหรับให้ระบบอื่นดึงสถิติ?';
    if (confirm(msg)) router.post('/admin/settings/api-token', {}, { preserveScroll: true });
};
const revoke = () => {
    if (confirm('ยกเลิก token? ระบบที่ดึงข้อมูลอยู่จะดึงไม่ได้จนกว่าจะสร้างใหม่')) {
        router.delete('/admin/settings/api-token', { preserveScroll: true });
    }
};

// http://IP ไม่มี navigator.clipboard (ต้อง HTTPS) → ใช้วิธีเลือกข้อความแล้ว copy แทน
const tokenInput = ref(null);
const copied = ref(null);
const copy = async (text, input, key) => {
    try {
        if (navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(text);
        else {
            input.select();
            document.execCommand('copy');
        }
        copied.value = key;
        setTimeout(() => (copied.value = null), 2000);
    } catch {
        input?.select();
    }
};

const curl = computed(() => `curl -H "Authorization: Bearer <token>" "${props.api.endpoint}"`);
const curlInput = ref(null);
</script>

<template>
    <div class="max-w-3xl space-y-4">
        <section class="card space-y-4 p-6">
            <div>
                <h2 class="text-lg font-bold">token สำหรับ API สถิติ</h2>
                <p class="text-sm text-muted">ให้ระบบอื่น (เช่น LibBoard) ดึงตัวเลขสถิติภาพรวมชุดเดียวกับเมนู "สถิติ" · ยอดรวมเท่านั้น ไม่มีชื่อ รูป หรือข้อมูลรายบุคคล · มีได้ทีละ 1 token</p>
            </div>

            <div v-if="api.new_token" class="space-y-2 rounded-xl border-2 border-sun-500 bg-sun-500/10 p-4">
                <p class="font-semibold">token ใหม่ (แสดงครั้งเดียว คัดลอกเก็บไว้ตอนนี้)</p>
                <div class="flex gap-2">
                    <input ref="tokenInput" :value="api.new_token" readonly class="input font-mono text-sm" aria-label="token ใหม่" @focus="$event.target.select()">
                    <button type="button" class="btn-navy shrink-0" @click="copy(api.new_token, tokenInput, 'token')"><Icon :name="copied === 'token' ? 'check' : 'copy'" :size="18" /> {{ copied === 'token' ? 'คัดลอกแล้ว' : 'คัดลอก' }}</button>
                </div>
                <p class="text-xs text-muted">ระบบเก็บเฉพาะค่าที่เข้ารหัสไว้ ออกจากหน้านี้แล้วจะดู token นี้อีกไม่ได้ ถ้าหายให้สร้างใหม่</p>
            </div>

            <dl class="grid gap-3 text-[15px] sm:grid-cols-3">
                <div>
                    <dt class="text-sm text-muted">สถานะ</dt>
                    <dd><span class="pill" :class="api.exists ? 'bg-green-100 text-green-800' : 'bg-soft-2 text-muted'">{{ api.exists ? 'มี token ใช้งานอยู่' : 'ยังไม่มี token' }}</span></dd>
                </div>
                <div>
                    <dt class="text-sm text-muted">สร้างเมื่อ</dt>
                    <dd>{{ when(api.created_at) }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-muted">ถูกเรียกใช้ล่าสุด</dt>
                    <dd>{{ api.exists && !api.last_used_at ? 'ยังไม่เคย' : when(api.last_used_at) }}</dd>
                </div>
            </dl>

            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn-primary" @click="generate"><Icon name="key-round" :size="18" /> {{ api.exists ? 'สร้าง token ใหม่' : 'สร้าง token' }}</button>
                <button v-if="api.exists" type="button" class="btn-outline" @click="revoke">ยกเลิก token</button>
            </div>
        </section>

        <section class="card space-y-3 p-6">
            <h2 class="text-lg font-bold">วิธีเรียกใช้</h2>
            <dl class="space-y-2 text-[15px]">
                <div><dt class="text-sm text-muted">URL</dt><dd class="font-mono text-sm break-all">GET {{ api.endpoint }}</dd></div>
                <div><dt class="text-sm text-muted">Header</dt><dd class="font-mono text-sm">Authorization: Bearer &lt;token&gt;</dd></div>
                <div><dt class="text-sm text-muted">ปีงบอื่น (ไม่ใส่ = ปีงบปัจจุบัน)</dt><dd class="font-mono text-sm">?fy=2569</dd></div>
            </dl>
            <div class="flex gap-2">
                <input ref="curlInput" :value="curl" readonly class="input font-mono text-xs" aria-label="ตัวอย่างคำสั่ง curl" @focus="$event.target.select()">
                <button type="button" class="btn-outline shrink-0" @click="copy(curl, curlInput, 'curl')"><Icon :name="copied === 'curl' ? 'check' : 'copy'" :size="18" /> {{ copied === 'curl' ? 'คัดลอกแล้ว' : 'คัดลอก' }}</button>
            </div>
            <ul class="list-disc space-y-1 pl-5 text-sm text-muted">
                <li>ส่งกลับเป็น JSON: วันนี้, ยอดรวมปีงบ, รายเดือน, แยกกลุ่มงาน, จำนวนบุคลากรแยกประเภท</li>
                <li>ตัวเลขอัปเดตทุก 5 นาที (ดู <span class="font-mono">generated_at</span>) · เรียกได้ไม่เกิน 60 ครั้ง/นาที</li>
                <li>token ผิดหรือถูกยกเลิก = ได้รหัส 401</li>
            </ul>
        </section>
    </div>
</template>
