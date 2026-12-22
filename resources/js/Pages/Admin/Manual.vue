<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import FadeSwap from '@/Components/FadeSwap.vue';
import Icon from '@/Components/Icon.vue';
import { thaiDate } from '@/utils/thaiDate';

// คู่มือ: staff เห็นคู่มือ staff · admin เห็น 2 แท็บ (staff | admin)
// แสดงทีละหัวข้อ (#sec-N ใน URL) · ไม่มี hash = หน้าแรกคู่มือ (การ์ดงานที่ใช้บ่อย + รายการหัวข้อ)
// HTML แปลงจาก resources/docs/*.md ฝั่ง server (escape HTML ดิบแล้ว)
const props = defineProps({ book: String, books: Array, intro: String, tasks: Array, sections: Array, updatedAt: String });

const readHash = () => (props.sections.some((s) => `#${s.id}` === location.hash) ? location.hash.slice(1) : null);
const current = ref(readHash());
const onHash = () => (current.value = readHash());
onMounted(() => window.addEventListener('hashchange', onHash));
onBeforeUnmount(() => window.removeEventListener('hashchange', onHash));
watch(current, () => window.scrollTo({ top: 0 }));

const index = computed(() => props.sections.findIndex((s) => s.id === current.value));
const section = computed(() => props.sections[index.value] ?? null);
const prev = computed(() => props.sections[index.value - 1] ?? null);
const next = computed(() => props.sections[index.value + 1] ?? null);

// ลิงก์ #sec-N ในเนื้อหาเปลี่ยนหัวข้อผ่าน hash ตามปกติ · เปลี่ยนเล่ม = กลับหน้าแรก
const open = (key) => key !== props.book && router.get('/staff/manual', { book: key });
const goHome = () => {
    history.pushState(null, '', location.pathname + location.search); // pushState ไม่ยิง hashchange จึงตั้งค่าเอง
    current.value = null;
};
</script>

<template>
    <Head title="คู่มือ" />
    <div class="space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-[26px] font-bold">คู่มือการใช้งาน</h1>
                <p class="text-[15px] text-muted">{{ books.find((b) => b.key === book)?.title }}<template v-if="updatedAt"> · ปรับปรุงล่าสุด {{ thaiDate(updatedAt) }}</template></p>
            </div>
            <div v-if="books.length > 1" class="flex gap-1 rounded-xl border border-line bg-white p-1" role="tablist">
                <button
                    v-for="b in books"
                    :key="b.key"
                    type="button"
                    role="tab"
                    :aria-selected="book === b.key"
                    class="rounded-[9px] px-4 py-2 text-sm"
                    :class="book === b.key ? 'bg-navy-700 font-bold text-white' : 'hover:bg-soft'"
                    @click="open(b.key)"
                >{{ b.title }}</button>
            </div>
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-[240px_minmax(0,1fr)]">
            <nav aria-label="สารบัญ" class="card p-3 lg:sticky lg:top-6">
                <button
                    type="button"
                    class="mb-1 flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-[15px]"
                    :class="!current ? 'bg-navy-700 font-bold text-white' : 'text-ink hover:bg-soft'"
                    @click="goHome"
                ><Icon name="house" :size="16" /> หน้าแรกคู่มือ</button>
                <div class="mb-1 mt-2 px-2.5 text-xs font-semibold tracking-wide text-muted">หัวข้อ</div>
                <ol class="space-y-0.5 text-[15px]">
                    <li v-for="(s, i) in sections" :key="s.id">
                        <a
                            :href="`#${s.id}`"
                            class="flex gap-2 rounded-lg px-2.5 py-2"
                            :class="current === s.id ? 'bg-navy-700 font-bold text-white' : 'text-ink hover:bg-soft'"
                            :aria-current="current === s.id ? 'page' : undefined"
                        ><span class="tabular-nums opacity-70">{{ i + 1 }}.</span>{{ s.title }}</a>
                    </li>
                </ol>
            </nav>

            <FadeSwap>
                <!-- หน้าแรกคู่มือ -->
                <div v-if="!section" :key="`${book}-home`" class="space-y-4">
                    <!-- eslint-disable-next-line vue/no-v-html -- เนื้อหาจากไฟล์ของระบบ แปลงฝั่ง server แบบ escape HTML ดิบ -->
                    <div v-if="intro" class="manual card p-6" v-html="intro" />

                    <section v-if="tasks.length" aria-labelledby="tasks-h">
                        <h2 id="tasks-h" class="mb-2.5 text-lg font-bold">งานที่ทำบ่อย</h2>
                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            <a v-for="t in tasks" :key="t.title" :href="`#${t.target}`" class="card group flex items-start gap-3.5 p-4 transition hover:-translate-y-0.5 hover:shadow-lg">
                                <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-sun-500 text-black"><Icon :name="t.icon" :size="22" /></span>
                                <span class="min-w-0">
                                    <span class="block font-bold text-ink group-hover:text-navy-700">{{ t.title }}</span>
                                    <span class="block text-sm text-muted">{{ t.desc }}</span>
                                </span>
                            </a>
                        </div>
                    </section>

                    <section aria-labelledby="all-h">
                        <h2 id="all-h" class="mb-2.5 text-lg font-bold">ทุกหัวข้อ</h2>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <a v-for="(s, i) in sections" :key="s.id" :href="`#${s.id}`" class="flex items-center gap-3 rounded-xl border border-line bg-white px-4 py-3 hover:border-navy-700">
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-navy-700 text-sm font-bold text-white">{{ i + 1 }}</span>
                                <span class="font-semibold text-ink">{{ s.title }}</span>
                                <Icon name="chevron-right" :size="18" class="ml-auto text-muted" />
                            </a>
                        </div>
                    </section>
                </div>

                <!-- หัวข้อที่เลือก -->
                <div v-else :key="`${book}-${section.id}`" class="space-y-3">
                    <article class="manual card p-6 sm:p-8">
                        <div class="mb-1 text-sm font-semibold text-muted">หัวข้อที่ {{ index + 1 }} / {{ sections.length }}</div>
                        <h2 class="manual-title">{{ section.title }}</h2>
                        <!-- eslint-disable-next-line vue/no-v-html -- เนื้อหาจากไฟล์ของระบบ แปลงฝั่ง server แบบ escape HTML ดิบ -->
                        <div v-html="section.html" />
                    </article>
                    <div class="flex flex-wrap justify-between gap-2">
                        <a v-if="prev" :href="`#${prev.id}`" class="btn-outline"><Icon name="chevron-left" :size="18" /> {{ prev.title }}</a>
                        <span v-else />
                        <a v-if="next" :href="`#${next.id}`" class="btn-navy">{{ next.title }} <Icon name="chevron-right" :size="18" /></a>
                    </div>
                </div>
            </FadeSwap>
        </div>
    </div>
</template>
