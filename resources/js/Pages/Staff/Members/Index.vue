<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
import FadeSwap from '@/Components/FadeSwap.vue';
import Modal from '@/Components/Modal.vue';
import MemberForm from './MemberForm.vue';
import MoveDialog from './MoveDialog.vue';
import SuspendDialog from './SuspendDialog.vue';
import DeleteDialog from './DeleteDialog.vue';
import { thaiDate } from '@/utils/thaiDate';

const props = defineProps({
    members: Object,
    filters: Object,
    counts: Object,
    tabCounts: Object, // { current, inactive }
    departments: Array,
    employmentTypes: Array,
    canAssignRoles: Boolean,
    groupTotals: { type: [Object, Array], default: () => ({}) }, // { department_id: จำนวน } · 0 = ไม่มีกลุ่มงาน
});

// ---------- ตัวกรอง ----------
const q = ref(props.filters.q ?? '');
const apply = (patch) => {
    router.get('/staff/members', { ...props.filters, q: q.value || undefined, page: undefined, ...patch }, { preserveState: true, preserveScroll: true, replace: true });
};
let t;
watch(q, () => {
    clearTimeout(t);
    t = setTimeout(() => apply({}), 350);
});
// ---------- 2 ตาราง: ใช้งานอยู่ | ระงับ / พ้นสภาพ ----------
const inactive = computed(() => props.filters.status === 'inactive');
const total = computed(() => props.tabCounts[inactive.value ? 'inactive' : 'current']);
const tabs = computed(() => [
    { value: undefined, label: 'ใช้งานอยู่', count: props.tabCounts.current, active: !inactive.value },
    { value: 'inactive', label: 'ระงับ / พ้นสภาพ', count: props.tabCounts.inactive, active: inactive.value },
]);
const switchTab = (value) => {
    selected.value = [];
    apply({ status: value });
};
const roleFilters = computed(() => [
    { value: undefined, label: 'ทั้งหมด', count: total.value },
    { value: 'admin', label: 'admin', count: props.counts.admin ?? 0 },
    { value: 'staff', label: 'staff', count: props.counts.staff ?? 0 },
    { value: 'member', label: 'member', count: props.counts.member ?? 0 },
]);

// ---------- เลือกหลายคนเพื่อย้ายกลุ่มงาน ----------
const selected = ref([]);
const allOnPage = computed(() => props.members.data.length > 0 && props.members.data.every((m) => selected.value.includes(m.id)));
const toggleAll = () => {
    const ids = props.members.data.map((m) => m.id);
    selected.value = allOnPage.value ? selected.value.filter((id) => !ids.includes(id)) : [...new Set([...selected.value, ...ids])];
};
const selectedMembers = computed(() => props.members.data.filter((m) => selected.value.includes(m.id)));

// ---------- dialog ----------
const editing = ref(null); // null = ปิด, {} = เพิ่มใหม่, member = แก้ไข
const moving = ref(null);
const suspending = ref(null);
const deleting = ref(null);
const historyOf = ref(null);
const history = ref([]);

const openHistory = async (m) => {
    historyOf.value = m;
    history.value = [];
    const res = await fetch(`/staff/members/${m.id}/history`, { headers: { Accept: 'application/json' } });
    history.value = await res.json();
};
const toggle = (m) => {
    if (m.is_active) suspending.value = m;
    else if (confirm(`เปิดใช้งาน ${m.full_name}?`)) router.post(`/staff/members/${m.id}/toggle`, {}, { preserveScroll: true });
};

// ---------- เลื่อนลำดับในกลุ่มงาน (บันทึกทันที) ----------
// กรองด้วยคำค้น/สิทธิ์ = เห็นไม่ครบทั้งกลุ่ม เลื่อนแล้วอาจสลับกับคนที่มองไม่เห็น จึงปิดปุ่มไว้
const canReorder = computed(() => !props.filters.q && !props.filters.role && !inactive.value);
const reordering = ref(false);
const reorder = (m, direction) => {
    reordering.value = true;
    router.post(`/staff/members/${m.id}/reorder`, { direction }, { preserveScroll: true, preserveState: true, onFinish: () => (reordering.value = false) });
};

// ---------- จัดกลุ่มตามกลุ่มงาน (แถวเรียงตามกลุ่มมาแล้ว รวมแถวที่ติดกันเป็นกลุ่มเดียว) ----------
const groups = computed(() => {
    const out = [];
    for (const m of props.members.data) {
        const key = m.department_id ?? 0;
        if (out[out.length - 1]?.key !== key) {
            out.push({ key, name: m.department ?? 'ไม่ระบุกลุ่มงาน', total: props.groupTotals[key] ?? null, rows: [] });
        }
        out[out.length - 1].rows.push(m);
    }
    return out;
});

const roleClass = { admin: 'bg-navy-700 text-white', staff: 'bg-sun-500 text-black', member: 'bg-soft text-ink' };
const status = (m) => (!m.is_active ? ['ระงับ', 'bg-soft text-muted'] : m.is_expired ? ['พ้นวันสิ้นสุด', 'bg-soft text-muted'] : !m.last_login_at && m.email ? ['รอ login ครั้งแรก', 'bg-sun-100 text-sun-800'] : ['ใช้งาน', 'bg-green-50 text-green-800']);
</script>

<template>
    <Head title="สมาชิก" />
    <div class="space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-[26px] font-bold">สมาชิก</h1>
                <p class="text-[15px] text-muted">{{ total }} คน · เข้าสู่ระบบด้วยอีเมลและรหัสผ่านที่ตั้งในหน้านี้</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button v-if="selected.length" type="button" class="btn-navy" @click="moving = selectedMembers">
                    <Icon name="arrow-right-left" :size="18" /> ย้ายกลุ่มงาน ({{ selected.length }})
                </button>
                <button type="button" class="btn-primary" @click="editing = {}"><Icon name="plus" :size="18" /> เพิ่มสมาชิก</button>
            </div>
        </div>

        <div class="flex w-fit gap-1 rounded-xl border border-line bg-white p-1" role="tablist">
            <button
                v-for="tb in tabs"
                :key="tb.label"
                type="button"
                role="tab"
                :aria-selected="tb.active"
                class="rounded-[9px] px-4 py-2 text-sm"
                :class="tb.active ? 'bg-navy-700 font-bold text-white' : 'hover:bg-soft'"
                @click="switchTab(tb.value)"
            >{{ tb.label }} <span class="opacity-70">{{ tb.count }}</span></button>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="relative min-w-[240px] flex-1">
                <Icon name="search" :size="18" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-navy-400" />
                <label for="q" class="sr-only">ค้นหา</label>
                <input id="q" v-model="q" class="input pl-10" placeholder="ค้นหาชื่อ อีเมล หรือรหัสลงเวลา">
            </div>
            <button
                v-for="r in roleFilters"
                :key="r.label"
                type="button"
                class="btn h-11 px-3.5 text-sm"
                :class="(filters.role ?? undefined) === r.value ? 'bg-navy-700 text-white' : 'border border-line-strong bg-white'"
                @click="apply({ role: r.value })"
            >{{ r.label }} <span class="opacity-70">{{ r.count }}</span></button>
            <label for="dept" class="sr-only">กลุ่มงาน</label>
            <select id="dept" class="input w-auto" :value="filters.department ?? ''" @change="apply({ department: $event.target.value || undefined })">
                <option value="">ทุกกลุ่มงาน</option>
                <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}{{ d.is_active ? '' : ' (ปิดใช้งาน)' }}</option>
            </select>
        </div>

        <FadeSwap>
        <section :key="inactive ? 'inactive' : 'current'" class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1120px] border-collapse text-sm">
                    <thead>
                        <tr class="bg-navy-700 text-left text-white">
                            <th class="w-10 px-3 py-3"><input type="checkbox" class="h-4 w-4 accent-sun-500" :checked="allOnPage" aria-label="เลือกทั้งหมดในหน้านี้" @change="toggleAll"></th>
                            <th v-if="!inactive" class="px-2 py-3 font-semibold">ลำดับ</th>
                            <th class="px-2 py-3 font-semibold">ชื่อ / อีเมล</th>
                            <th class="px-2 py-3 font-semibold">รหัส</th>
                            <th class="px-2 py-3 font-semibold">ตำแหน่ง</th>
                            <th class="px-2 py-3 font-semibold">ประเภท</th>
                            <th class="px-2 py-3 font-semibold">สิทธิ์</th>
                            <th class="px-2 py-3 text-center font-semibold">มือถือ</th>
                            <th class="px-2 py-3 font-semibold">สถานะ</th>
                            <th class="px-2 py-3"><span class="sr-only">จัดการ</span></th>
                        </tr>
                    </thead>
                    <tbody v-if="!members.data.length">
                        <tr><td colspan="10" class="px-4 py-10 text-center text-muted">{{ inactive && !total ? 'ยังไม่มีคนที่ระงับหรือพ้นสภาพ' : 'ไม่พบสมาชิก' }}</td></tr>
                    </tbody>
                    <!-- จัดกลุ่มตามกลุ่มงานเหมือนหน้ารายวัน (ข้อมูลเรียงตามลำดับกลุ่มงานมาจาก server) -->
                    <tbody v-for="g in groups" :key="g.key">
                        <tr class="bg-soft-2">
                            <td colspan="10" class="px-3 py-2 font-bold">{{ g.name }} <span v-if="g.total !== null" class="text-[13px] font-medium text-muted">· {{ g.total }} คน</span></td>
                        </tr>
                        <tr v-for="m in g.rows" :key="m.id" class="border-b border-soft" :class="{ 'bg-page': selected.includes(m.id) }">
                            <td class="px-3 py-2.5"><input v-model="selected" type="checkbox" :value="m.id" class="h-4 w-4 accent-navy-700" :aria-label="`เลือก ${m.full_name}`"></td>
                            <td v-if="!inactive" class="px-2 py-2.5">
                                <div class="flex">
                                    <button type="button" class="btn-ghost h-8 px-1.5" title="เลื่อนขึ้น" :disabled="!canReorder || reordering || m.is_first" :aria-label="`เลื่อน ${m.full_name} ขึ้น`" @click="reorder(m, 'up')"><Icon name="arrow-up" :size="16" /></button>
                                    <button type="button" class="btn-ghost h-8 px-1.5" title="เลื่อนลง" :disabled="!canReorder || reordering || m.is_last" :aria-label="`เลื่อน ${m.full_name} ลง`" @click="reorder(m, 'down')"><Icon name="arrow-down" :size="16" /></button>
                                </div>
                            </td>
                            <td class="px-2 py-2.5">
                                <div class="flex items-center gap-2.5">
                                    <div class="flex h-[34px] w-[34px] shrink-0 items-center justify-center rounded-full bg-soft-2 text-[13px] font-bold text-navy-700">{{ m.first_name.slice(0, 2) }}</div>
                                    <div>
                                        <div class="font-semibold">{{ m.full_name }}<span v-if="m.flex_time" class="pill ml-1.5 bg-soft-2 text-xs text-navy-700">เวลายืดหยุ่น</span></div>
                                        <div class="text-xs text-muted">
                                            {{ m.email ?? 'ไม่มีอีเมล (ลงเวลาที่ kiosk อย่างเดียว)' }}
                                            <span v-if="m.email && !m.has_password" class="pill ml-1 bg-orange-100 text-xs text-orange-800">ยังไม่ตั้งรหัสผ่าน</span>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-2 py-2.5">{{ m.employee_code ?? '—' }}</td>
                            <td class="px-2 py-2.5">{{ m.position || '—' }}</td>
                            <td class="px-2 py-2.5 text-muted">
                                {{ m.employment_type ?? '—' }}
                                <div v-if="m.end_date" class="text-xs">ถึง {{ thaiDate(m.end_date, { short: true }) }}</div>
                            </td>
                            <td class="px-2 py-2.5"><span class="pill" :class="roleClass[m.role]">{{ m.role }}</span></td>
                            <td class="px-2 py-2.5 text-center font-bold" :class="m.mobile_checkin ? 'text-green-800' : 'text-navy-300'">{{ m.mobile_checkin ? '✓' : '—' }}</td>
                            <td class="px-2 py-2.5"><span class="pill" :class="status(m)[1]">{{ status(m)[0] }}</span></td>
                            <td class="px-2 py-2.5">
                                <div class="flex justify-end gap-1">
                                    <button type="button" class="btn-ghost h-9 px-2" title="แก้ไข" :aria-label="`แก้ไข ${m.full_name}`" @click="editing = m"><Icon name="pencil" :size="17" /></button>
                                    <button type="button" class="btn-ghost h-9 px-2" title="ย้ายกลุ่มงาน" :aria-label="`ย้ายกลุ่มงาน ${m.full_name}`" @click="moving = [m]"><Icon name="arrow-right-left" :size="17" /></button>
                                    <button type="button" class="btn-ghost h-9 px-2" title="ประวัติกลุ่มงาน" :aria-label="`ประวัติกลุ่มงาน ${m.full_name}`" @click="openHistory(m)"><Icon name="history" :size="17" /></button>
                                    <button type="button" class="btn-ghost h-9 px-2" :title="m.is_active ? 'ระงับ' : 'เปิดใช้งาน'" :aria-label="`${m.is_active ? 'ระงับ' : 'เปิดใช้งาน'} ${m.full_name}`" @click="toggle(m)">
                                        <Icon :name="m.is_active ? 'user-minus' : 'user-check'" :size="17" />
                                    </button>
                                    <button v-if="!m.is_active" type="button" class="btn-ghost h-9 px-2 text-red-700" title="ลบออกจากระบบ" :aria-label="`ลบ ${m.full_name} ออกจากระบบ`" @click="deleting = m"><Icon name="trash-2" :size="17" /></button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="members.last_page > 1" class="flex flex-wrap items-center justify-between gap-2 border-t border-line px-4 py-3 text-sm">
                <span class="text-muted">แสดง {{ members.from }}–{{ members.to }} จาก {{ members.total }}</span>
                <div class="flex flex-wrap gap-1">
                    <template v-for="link in members.links" :key="link.label">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            class="min-w-9 rounded-lg px-2.5 py-1.5 text-center"
                            :class="link.active ? 'bg-navy-700 font-bold text-white' : 'hover:bg-soft'"
                        ><span v-html="link.label.replace('pagination.previous', '‹').replace('pagination.next', '›')" /></Link>
                    </template>
                </div>
            </div>
        </section>
        </FadeSwap>
        <p class="text-[13px] text-muted">"รอ login ครั้งแรก" = เพิ่มอีเมลแล้วแต่ยังไม่เคยเข้าระบบ · ระงับหรือเลยวันสิ้นสุดแล้วย้ายไปแท็บ "ระงับ / พ้นสภาพ" ข้อมูลเดิมยังอยู่ครบ (คนที่พ้นวันสิ้นสุด แก้วันสิ้นสุดเพื่อกลับมาใช้งาน) · ลบออกจากระบบได้เฉพาะคนที่ถูกระงับแล้ว · กลุ่มงานเปลี่ยนผ่านปุ่ม "ย้ายกลุ่มงาน" เพื่อเก็บวันที่มีผล · ลูกศรในช่องลำดับใช้กับหน้ารายวัน สรุปภาพรวม และ PDF/Excel ด้วย (เลื่อนไม่ได้ขณะค้นหาหรือกรองสิทธิ์)</p>
    </div>

    <MemberForm
        v-if="editing"
        :member="editing.id ? editing : null"
        :departments="departments"
        :employment-types="employmentTypes"
        :can-assign-roles="canAssignRoles"
        @close="editing = null"
    />
    <MoveDialog v-if="moving" :members="moving" :departments="departments" @close="moving = null; selected = []" />
    <SuspendDialog v-if="suspending" :member="suspending" @close="suspending = null" />
    <DeleteDialog v-if="deleting" :member="deleting" @close="deleting = null" />
    <Modal v-if="historyOf" :title="`ประวัติกลุ่มงาน · ${historyOf.full_name}`" width="max-w-lg" @close="historyOf = null">
        <p v-if="!history.length" class="text-muted">กำลังโหลด…</p>
        <ol class="space-y-2">
            <li v-for="h in history" :key="h.id" class="rounded-xl bg-page px-3.5 py-2.5 text-sm">
                <div class="font-semibold">{{ h.department }}</div>
                <div class="text-muted">มีผล {{ thaiDate(h.effective_from) }}<span v-if="h.by"> · โดย {{ h.by }}</span><span v-if="h.note"> · {{ h.note }}</span></div>
            </li>
        </ol>
    </Modal>
</template>
