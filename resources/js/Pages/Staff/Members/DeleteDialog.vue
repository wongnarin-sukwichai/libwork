<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';

// ลบถาวร: เฉพาะคนที่ถูกระงับแล้ว · มีประวัติต้องพิมพ์ชื่อยืนยัน (server ตรวจซ้ำ)
const props = defineProps({ member: { type: Object, required: true } });
const emit = defineEmits(['close']);

const form = useForm({ confirm_name: '' });
const hasHistory = computed(() => props.member.attendances_count + props.member.leaves_count > 0);
const ready = computed(() => !hasHistory.value || form.confirm_name.trim() === props.member.full_name);
const submit = () => form.delete(`/staff/members/${props.member.id}`, { preserveScroll: true, onSuccess: () => emit('close') });
</script>

<template>
    <Modal :title="`ลบออกจากระบบ · ${member.full_name}`" width="max-w-lg" @close="emit('close')">
        <form id="delete-form" class="space-y-4" @submit.prevent="submit">
            <div v-if="hasHistory" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">
                <p class="font-bold">ข้อมูลที่จะหายถาวร</p>
                <ul class="mt-1 list-disc pl-5">
                    <li>ลงเวลา {{ member.attendances_count }} รายการ พร้อมรูปถ่าย</li>
                    <li>ใบลา {{ member.leaves_count }} รายการ พร้อมไฟล์แนบ</li>
                    <li>ยอดวันลาสะสมและประวัติกลุ่มงาน</li>
                </ul>
                <p class="mt-2">รายงานย้อนหลังและงวดที่ปิดแล้วจะไม่มีคนนี้อีก ถ้ายังต้องใช้รายงาน ให้ระงับไว้เฉย ๆ</p>
            </div>
            <p v-else class="text-sm">คนนี้ไม่มีประวัติลงเวลาและวันลา</p>
            <p class="text-sm font-semibold">ลบแล้วกู้คืนไม่ได้</p>
            <div v-if="hasHistory">
                <label for="dl-name" class="label">พิมพ์ "{{ member.full_name }}" เพื่อยืนยัน</label>
                <input id="dl-name" v-model="form.confirm_name" class="input" autocomplete="off">
                <p v-if="form.errors.confirm_name" class="field-error">{{ form.errors.confirm_name }}</p>
            </div>
        </form>
        <template #footer>
            <button type="button" class="btn-outline" @click="emit('close')">ยกเลิก</button>
            <button type="submit" form="delete-form" class="btn bg-red-700 text-white disabled:opacity-50" :disabled="!ready || form.processing">ลบถาวร</button>
        </template>
    </Modal>
</template>
