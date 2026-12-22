<script setup>
import { nextTick, onMounted, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';

// เข้าสู่ระบบแบบ modal (เปิดจากปุ่มบนแถบหัว หรือเข้า /login ตรง ๆ) · อีเมล + รหัสผ่านในฐานข้อมูล
const emit = defineEmits(['close']);

const form = useForm({ email: '', password: '' });
const submit = () => form.post('/login', { onFinish: () => form.reset('password') });

const emailInput = ref(null);
onMounted(() => nextTick(() => emailInput.value?.focus()));
</script>

<template>
    <Modal title="เข้าสู่ระบบ" width="max-w-md" @close="emit('close')">
        <p class="mb-5 text-sm text-muted">ใช้อีเมลและรหัสผ่านที่ผู้ดูแลระบบตั้งให้ · ลืมรหัสผ่านติดต่อผู้ดูแลระบบ</p>

        <form class="space-y-3.5" @submit.prevent="submit">
            <div>
                <label for="login-email" class="label">อีเมล</label>
                <input id="login-email" ref="emailInput" v-model="form.email" type="email" class="input" autocomplete="username" required>
                <p v-if="form.errors.email" class="field-error">{{ form.errors.email }}</p>
            </div>
            <div>
                <label for="login-password" class="label">รหัสผ่าน</label>
                <input id="login-password" v-model="form.password" type="password" class="input" autocomplete="current-password" required>
            </div>
            <button type="submit" class="btn-navy h-12 w-full" :disabled="form.processing">เข้าสู่ระบบ</button>
        </form>
    </Modal>
</template>
