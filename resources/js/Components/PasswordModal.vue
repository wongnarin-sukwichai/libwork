<script setup>
import { nextTick, onMounted, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';

// ผู้ใช้เปลี่ยนรหัสผ่านของตัวเอง (เปิดจากกล่องชื่อผู้ใช้ท้าย sidebar) · ลืมรหัสเดิม = ให้ admin ตั้งใหม่ในหน้าสมาชิก
const emit = defineEmits(['close']);

const form = useForm({ current_password: '', password: '', password_confirmation: '' });
const submit = () => form.put('/me/password', {
    preserveScroll: true,
    onSuccess: () => emit('close'),
    onFinish: () => form.reset(),
});

const first = ref(null);
onMounted(() => nextTick(() => first.value?.focus()));
</script>

<template>
    <Modal title="เปลี่ยนรหัสผ่าน" width="max-w-md" @close="emit('close')">
        <form id="password-form" class="space-y-3.5" @submit.prevent="submit">
            <div>
                <label for="pw-current" class="label">รหัสผ่านเดิม</label>
                <input id="pw-current" ref="first" v-model="form.current_password" type="password" class="input" autocomplete="current-password" required>
                <p v-if="form.errors.current_password" class="field-error">{{ form.errors.current_password }}</p>
            </div>
            <div>
                <label for="pw-new" class="label">รหัสผ่านใหม่</label>
                <input id="pw-new" v-model="form.password" type="password" class="input" autocomplete="new-password" minlength="8" required>
                <p class="mt-1 text-xs text-muted">อย่างน้อย 8 ตัวอักษร</p>
                <p v-if="form.errors.password" class="field-error">{{ form.errors.password }}</p>
            </div>
            <div>
                <label for="pw-confirm" class="label">ยืนยันรหัสผ่านใหม่</label>
                <input id="pw-confirm" v-model="form.password_confirmation" type="password" class="input" autocomplete="new-password" required>
            </div>
            <p class="text-xs text-muted">ลืมรหัสผ่านเดิม ให้ผู้ดูแลระบบตั้งใหม่ให้</p>
        </form>
        <template #footer>
            <button type="button" class="btn-outline" @click="emit('close')">ยกเลิก</button>
            <button type="submit" form="password-form" class="btn-primary" :disabled="form.processing">บันทึก</button>
        </template>
    </Modal>
</template>
