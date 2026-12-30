<script setup>
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import { isoDate } from '@/utils/thaiDate';

// ระงับบัญชี: วันทำงานวันสุดท้ายเก็บเป็นวันสิ้นสุด รายงานจึงแสดงครบถึงวันนั้น
const props = defineProps({ member: { type: Object, required: true } });
const emit = defineEmits(['close']);

const today = isoDate();
const form = useForm({ end_date: props.member.end_date && props.member.end_date < today ? props.member.end_date : today });
const submit = () => form.post(`/staff/members/${props.member.id}/toggle`, { preserveScroll: true, onSuccess: () => emit('close') });
</script>

<template>
    <Modal :title="`ระงับ · ${member.full_name}`" width="max-w-lg" @close="emit('close')">
        <form id="suspend-form" class="space-y-3" @submit.prevent="submit">
            <div>
                <label for="sp-date" class="label">วันทำงานวันสุดท้าย</label>
                <input id="sp-date" v-model="form.end_date" type="date" class="input" :max="today" required>
                <p v-if="form.errors.end_date" class="field-error">{{ form.errors.end_date }}</p>
            </div>
            <p class="text-sm text-muted">ลงเวลาและเข้าสู่ระบบไม่ได้ทันที · รายงานแสดงข้อมูลถึงวันที่เลือก · เปิดใช้งานกลับได้ในแท็บ "ระงับ / พ้นสภาพ"</p>
        </form>
        <template #footer>
            <button type="button" class="btn-outline" @click="emit('close')">ยกเลิก</button>
            <button type="submit" form="suspend-form" class="btn-primary" :disabled="form.processing">ระงับ</button>
        </template>
    </Modal>
</template>
