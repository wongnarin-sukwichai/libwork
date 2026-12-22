// ถ่ายภาพหน้าจอประกอบคู่มือ (public/img/manual/*.png) ด้วย Chrome ในเครื่อง
// - เบลอชื่อ อีเมล รหัสลงเวลา และรูปลงเวลาของบุคลากรจริง (PDPA) · ผู้ใช้ตัวอย่าง mock*@libwork.test ไม่เบลอ
// - วาดกรอบ + วงกลมเลข ①②③ ตรงจุดที่คู่มืออ้างถึง (เลขตรงกับขั้นตอนในไฟล์ resources/docs/*.md)
// - ที่อยู่ localhost ในภาพเปลี่ยนเป็นที่อยู่จริง http://202.28.32.99:8083
//
// ใช้: node scripts/manual-shots.mjs [ชื่อภาพ ...]   (ไม่ใส่ = ถ่ายทุกภาพ) · ถ่ายแล้วต้องเปิดดูว่าเลขไม่ทับปุ่ม
// ต้องตั้ง (env): MANUAL_EMAIL, MANUAL_PASSWORD = บัญชี admin ที่ใช้ login (ไม่เก็บรหัสไว้ในไฟล์)
// ตั้งได้ (env): MANUAL_BASE (ค่าเริ่มต้น http://localhost/libwork_new/public), CHROME_PATH
// ต้องมีข้อมูลตัวอย่างก่อน: php artisan libwork:mock 2026-12-21 · ถ่ายเสร็จแล้วลบ: libwork:mock --clean + ลบเครื่อง kiosk ตัวอย่าง
// หมายเหตุ: สร้างเครื่อง kiosk "จอชั้น 1 (ตัวอย่าง)" ในฐานข้อมูลเพื่อถ่ายหน้าจอ kiosk (ใช้เฉพาะเครื่องพัฒนา)
import { execFileSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const OUT = resolve(ROOT, 'public/img/manual');
const BASE = process.env.MANUAL_BASE ?? 'http://localhost/libwork_new/public';
const EMAIL = process.env.MANUAL_EMAIL;
const PASSWORD = process.env.MANUAL_PASSWORD;
if (!EMAIL || !PASSWORD) {
    console.error('ตั้ง MANUAL_EMAIL และ MANUAL_PASSWORD (บัญชี admin) ก่อนรัน');
    process.exit(1);
}
const CHROME = process.env.CHROME_PATH ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const REAL_URL = 'http://202.28.32.99:8083';
const DATE = '2026-12-21'; // วันที่มีข้อมูลตัวอย่าง
const MAIN = 'main[data-page-content] > div';

const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const clickText = (sel, text) => (page) => page.evaluate((sel, text) => [...document.querySelectorAll(sel)].find((el) => el.textContent.trim().includes(text)).click(), sel, text);
const openDialog = (sel, text, ready = '[role=dialog]') => async (page) => {
    await clickText(sel, text)(page);
    await page.waitForSelector(ready);
    await wait(400);
};

// ---------- ภาพแต่ละภาพ ----------
// url · clip: selector ที่ตัดภาพ (หลายตัว = รวมกรอบ) · clipHeight · pad · height (ความสูงจอ) · guest (ยังไม่ login)
// keepRows: [selector, จำนวน] ซ่อนแถวที่เกิน · prepare(page) · marks: [{ n, sel, text?, nth?, at: 'left' }]
const SHOTS = {
    // ===== คู่มือ staff =====
    login: {
        guest: true,
        url: '/login',
        clip: ['[role=dialog]'],
        pad: 56,
        marks: [
            { n: 1, sel: '[role=dialog] input[type=email]', at: 'left' },
            { n: 2, sel: '[role=dialog] input[type=password]', at: 'left' },
            { n: 3, sel: '[role=dialog] button[type=submit]', at: 'left' },
        ],
    },
    'sidebar-user': {
        url: '/staff',
        clip: ['nav .mt-auto > div'],
        pad: 30,
        marks: [
            { n: 1, sel: 'nav button[aria-label="เปลี่ยนรหัสผ่าน"]' },
            { n: 2, sel: 'nav button[aria-label="ออกจากระบบ"]' },
        ],
    },
    password: {
        url: '/staff',
        prepare: async (page) => {
            await page.click('nav button[aria-label="เปลี่ยนรหัสผ่าน"]');
            await page.waitForSelector('#pw-current');
            await wait(300);
        },
        clip: ['[role=dialog]'],
        pad: 56,
        marks: [
            { n: 1, sel: '#pw-current', at: 'left' },
            { n: 2, sel: '#pw-new', at: 'left' },
            { n: 3, sel: '#pw-confirm', at: 'left' },
            { n: 4, sel: '[role=dialog] button[type=submit]' },
        ],
    },
    'daily-overview': {
        url: `/staff?date=${DATE}`,
        clip: [`${MAIN} > div:nth-child(1)`, `${MAIN} > div:nth-child(3)`],
        marks: [
            { n: 1, sel: 'input#dt' },
            { n: 2, sel: 'button', text: 'บันทึกลา', nth: 0 },
            { n: 3, sel: 'a', text: 'PDF' },
            { n: 4, sel: `${MAIN} > div:nth-child(2)` },
            { n: 5, sel: `${MAIN} > div:nth-child(3) > div:first-child` },
            { n: 6, sel: 'main a', text: 'งวด' },
        ],
    },
    'daily-rows': {
        url: `/staff?date=${DATE}`,
        // เหลือแถวจริงแถวแรก (เบลอชื่อ) + แถวตัวอย่าง ให้เห็นสถานะหลายแบบในภาพเดียว
        prepare: async (page) => {
            await page.evaluate(() => {
                const rows = [...document.querySelectorAll('main section.card tbody tr')].filter((r) => r.querySelectorAll('td').length > 1);
                const firstReal = rows.find((r) => !r.textContent.includes('ตัวอย่าง'));
                rows.forEach((r) => { if (r !== firstReal && !r.textContent.includes('ตัวอย่าง')) r.style.display = 'none'; });
                document.querySelector('main section.card + p')?.remove();
                document.querySelectorAll('main section.card tbody').forEach((tb) => {
                    if (![...tb.rows].some((r) => r.cells.length > 1 && r.style.display !== 'none')) tb.style.display = 'none';
                });
            });
        },
        clip: ['main section.card'],
        marks: [
            { n: 1, sel: 'tbody tr td:nth-child(6)', at: 'left' },
            { n: 2, sel: 'tbody button', text: 'เพิ่มเวลา', at: 'left' },
            { n: 3, sel: 'tbody button', text: 'แก้ไขเวลา', at: 'left' },
        ],
    },
    'daily-edit': {
        url: `/staff?date=${DATE}`,
        prepare: async (page) => {
            await page.evaluate(() => [...document.querySelectorAll('tbody tr')].find((r) => r.textContent.includes('มาสาย')).querySelector('td:last-child button').click());
            await page.waitForSelector('[role=dialog] #a-reason');
            await page.type('#a-reason', 'ลืมลงเวลาออก แจ้งทางไลน์กลุ่มงาน');
            await page.waitForFunction(() => !document.querySelector('[role=dialog]').textContent.includes('กำลังโหลด'));
        },
        clip: ['[role=dialog]'],
        pad: 56,
        marks: [
            { n: 1, sel: '[role=dialog] .grid', at: 'left' },
            { n: 2, sel: '[role=dialog] #a-note', at: 'left' },
            { n: 3, sel: '[role=dialog] #a-reason', at: 'left' },
            { n: 4, sel: '[role=dialog] button[type=submit]' },
        ],
    },
    'leave-form': {
        url: '/staff/leaves',
        prepare: async (page) => {
            await page.click('#who');
            await page.type('#who', 'มาสาย');
            await page.waitForSelector('[role=option]');
            await page.evaluate(() => document.querySelector('[role=option]').dispatchEvent(new MouseEvent('mousedown', { bubbles: true })));
            await page.waitForNetworkIdle(); // เลือกคนแล้วหน้าโหลดข้อมูลของคนนั้นใหม่ ต้องรอก่อนกรอกช่องอื่น
            await clickText('form button', 'ลาป่วย')(page);
            // ต้องพิมพ์ผ่านแป้นพิมพ์ (ตั้งค่า value ตรง ๆ แล้ว Vue ไม่รับ) · จอภาษาไทยเรียง วัน/เดือน/ปี ค.ศ.
            for (const id of ['#d1', '#d2']) {
                await page.focus(id);
                await page.keyboard.type('22122026');
            }
            await page.type('#why', 'ไม่สบาย มีใบรับรองแพทย์');
            await page.waitForFunction(() => document.querySelector('form').textContent.includes('วันทำการ'));
            await wait(400);
        },
        clip: ['form.card'],
        pad: 56,
        marks: [
            { n: 1, sel: '#who', at: 'left' },
            { n: 2, sel: 'form fieldset', at: 'left' },
            { n: 3, sel: 'form .grid.grid-cols-2', at: 'left' },
            { n: 4, sel: 'form .flex.flex-wrap.gap-4', at: 'left' },
            { n: 5, sel: '#why', at: 'left' },
            { n: 6, sel: 'form .bg-soft', at: 'left' },
            { n: 7, sel: 'form button[type=submit]' },
        ],
    },
    'leave-list': {
        url: '/staff/leaves',
        clip: ['main section.card'],
        marks: [
            { n: 1, sel: 'main section.card button[aria-label^="แก้ไข"]' },
            { n: 2, sel: 'main section.card button:last-of-type', nth: 1 },
        ],
    },
    calendar: {
        url: '/calendar?month=2026-12',
        clip: [MAIN],
        clipHeight: 760,
        marks: [
            { n: 1, sel: 'main button', text: 'วันนี้' },
            { n: 2, sel: 'main button, main a', text: 'บันทึกวันลา' },
            { n: 3, sel: 'main button, main a', text: 'กำหนดวันล่วงเวลาพิเศษ' },
        ],
    },
    person: {
        url: '/staff/person?user=64&from=2026-12-15&to=2026-12-21',
        clip: [MAIN],
        marks: [
            { n: 1, sel: 'main input[role=combobox]', at: 'tr' },
            { n: 2, sel: 'main input[type=date]', at: 'tr' },
            { n: 3, sel: 'main button', text: 'เดือนนี้', at: 'tr' },
            { n: 4, sel: 'main label', text: 'แสดงรูปใน PDF' },
            { n: 5, sel: 'main a', text: 'PDF พร้อมช่องลงนาม' },
        ],
    },
    summary: {
        url: '/staff/summary?from=2026-12-01&to=2026-12-21',
        keepRows: ['main table tbody tr', 8],
        prepare: (page) => page.evaluate(() => {
            document.querySelectorAll('main table tfoot').forEach((t) => (t.style.display = 'none'));
            document.querySelectorAll('main[data-page-content] > div > p').forEach((p) => p.remove());
        }),
        clip: [MAIN],
        clipHeight: 760,
        marks: [
            { n: 1, sel: 'main input[type=date]', at: 'tr' },
            { n: 2, sel: 'main button', text: 'ปีงบ 2570', at: 'tr' },
            { n: 3, sel: 'main button', text: 'กราฟ' },
            { n: 4, sel: 'main a', text: 'PDF' },
        ],
    },
    'summary-chart': {
        url: '/staff/summary?from=2026-10-01&to=2026-12-21',
        prepare: async (page) => {
            await clickText('main button', 'กราฟ')(page);
            await wait(1500);
        },
        clip: [MAIN],
        clipHeight: 900,
    },
    stats: {
        url: '/staff/stats',
        clip: [MAIN],
        clipHeight: 1000,
        pad: 50,
        marks: [
            { n: 1, sel: 'main select' },
            { n: 2, sel: 'main h2', text: 'วันนี้', card: true },
            { n: 3, sel: 'main h2', text: 'ยอดรวมปีงบ', at: 'left' },
            { n: 4, sel: 'main h2, main h3', text: 'วันลาและไปราชการ รายเดือน', card: true },
        ],
    },
    carry: {
        url: '/staff/carry-over',
        keepRows: ['main table tbody tr', 5],
        clip: [MAIN],
        marks: [
            { n: 1, sel: `${MAIN} > div:nth-child(2)` },
            { n: 2, sel: 'main tbody td button', at: 'left' },
            { n: 3, sel: 'main tbody button[aria-pressed]' },
            { n: 4, sel: 'main button', text: 'คำนวณร่างใหม่' },
            { n: 5, sel: 'main button', text: 'ยืนยันยอดยกมา' },
        ],
    },
    'carry-edit': {
        url: '/staff/carry-over',
        prepare: async (page) => {
            await page.evaluate(() => document.querySelector('main tbody td button').click());
            await page.waitForSelector('#co-v');
            await page.click('#co-v', { clickCount: 3 });
            await page.type('#co-v', '12');
            const inputs = await page.$$('[role=dialog] input, [role=dialog] textarea');
            await inputs[1].type('ยอดสะสมจากระบบเดิม ตรวจกับทะเบียนประวัติแล้ว');
        },
        clip: ['[role=dialog]'],
        pad: 56,
        marks: [
            { n: 1, sel: '#co-v', at: 'left' },
            { n: 2, sel: '[role=dialog] input:not(#co-v), [role=dialog] textarea', at: 'left' },
            { n: 3, sel: '[role=dialog] button[type=submit]' },
        ],
    },
    close: {
        url: '/staff/close?month=2026-12',
        keepRows: ['main table tbody tr', 4],
        clip: [MAIN],
        marks: [
            { n: 1, sel: 'main button[aria-label="เดือนก่อนหน้า"]' },
            { n: 2, sel: `${MAIN} > div:nth-child(2)` },
            { n: 3, sel: 'main tbody button, main tbody a', text: 'บันทึกลา' },
            { n: 4, sel: 'main tbody button', text: 'รับทราบ' },
            { n: 5, sel: 'main button', text: 'ยืนยันปิดงวด' },
        ],
    },
    'close-ack': {
        url: '/staff/close?month=2026-12',
        prepare: async (page) => {
            await openDialog('main tbody button', 'รับทราบ', '#ack-n')(page);
            await page.type('#ack-n', 'ไปอบรมภายนอก มีหนังสือแจ้งแล้ว');
        },
        clip: ['[role=dialog]'],
        pad: 56,
        marks: [
            { n: 1, sel: '#ack-n', at: 'left' },
            { n: 2, sel: '[role=dialog] button[type=submit]' },
        ],
    },
    kiosk: {
        kiosk: true,
        url: '/kiosk',
        height: 900,
        // ภาพกล้องจำลองเป็นลายทดสอบสีเขียว → ซ่อนเป็นพื้นเทา
        prepare: async (page) => {
            await wait(2500);
            await page.evaluate(() => document.querySelectorAll('video').forEach((v) => { v.style.visibility = 'hidden'; v.parentElement.style.background = '#cfd6e3'; }));
        },
        clip: ['body > div'],
        clipHeight: 600,
        pad: 0,
        marks: [
            { n: 1, sel: 'div', text: 'พร้อมใช้งาน', last: true },
            { n: 2, sel: '#code', at: 'tr' },
            { n: 3, sel: 'button', text: 'ลงเวลาเข้า' },
            { n: 4, sel: 'button', text: 'ลงเวลาออก' },
            { n: 5, sel: 'button', text: 'เข้า OT' },
        ],
    },

    // ===== คู่มือ admin =====
    members: {
        url: '/staff/members',
        keepRows: ['main table tbody tr', 6],
        clip: [MAIN],
        marks: [
            { n: 1, sel: 'main button', text: 'เพิ่มสมาชิก' },
            { n: 2, sel: 'main input[type=search], main input[placeholder*="ค้นหา"]' },
            { n: 3, sel: 'main button[title="แก้ไข"]' },
            { n: 4, sel: 'main button[title="ย้ายกลุ่มงาน"]' },
            { n: 5, sel: 'main button[title="ระงับ"]' },
            { n: 6, sel: 'main span', text: 'ยังไม่ตั้งรหัสผ่าน', at: 'tr' },
        ],
    },
    'member-form': {
        url: '/staff/members',
        height: 1500,
        prepare: async (page) => {
            await page.evaluate(() => [...document.querySelectorAll('main tbody tr')].find((r) => r.textContent.includes('มาปกติ')).querySelector('button[title="แก้ไข"]').click());
            await page.waitForSelector('#f-email');
            await wait(400);
        },
        clip: ['[role=dialog]'],
        pad: 56,
        marks: [
            { n: 1, sel: '#f-email', at: 'left' },
            { n: 2, sel: '#f-code', at: 'tr' },
            { n: 3, sel: '#f-password', at: 'left' },
            { n: 4, sel: '#f-end', at: 'tr' },
            { n: 5, sel: '#f-role', at: 'left' },
            { n: 6, sel: '[role=dialog] label', text: 'มีสิทธิ์ลง OT', at: 'left' },
            { n: 7, sel: '[role=dialog] button[type=submit]' },
        ],
    },
    'member-move': {
        url: '/staff/members',
        prepare: async (page) => {
            await page.evaluate(() => [...document.querySelectorAll('main tbody tr')].find((r) => r.textContent.includes('มาปกติ')).querySelector('button[title="ย้ายกลุ่มงาน"]').click());
            await page.waitForSelector('#mv-date');
            await wait(300);
        },
        clip: ['[role=dialog]'],
        pad: 56,
        marks: [
            { n: 1, sel: '#mv-dept', at: 'left' },
            { n: 2, sel: '#mv-date', at: 'left' },
            { n: 3, sel: '#mv-note', at: 'left' },
            { n: 4, sel: '[role=dialog] button[type=submit]' },
        ],
    },
    'settings-general': {
        url: '/admin/settings?tab=general',
        clip: [MAIN],
        marks: [
            { n: 1, sel: 'main [role=tablist]' },
            { n: 2, sel: 'main input', at: 'left' },
            { n: 3, sel: 'main input', nth: 1, at: 'left' },
            { n: 4, sel: 'main label', text: 'แสดงประเภทการลา', at: 'left' },
        ],
    },
    'settings-departments': {
        url: '/admin/settings?tab=departments',
        clip: [MAIN],
        clipHeight: 620,
        marks: [
            { n: 1, sel: 'main button', text: 'เพิ่มกลุ่มงาน' },
            { n: 2, sel: 'main tbody td:first-child' },
            { n: 3, sel: 'main tbody button', text: 'แก้ไข' },
        ],
    },
    'settings-schedules': {
        url: '/admin/settings?tab=schedules',
        clip: [MAIN],
        marks: [
            { n: 1, sel: 'main tbody button', text: 'แก้ไข' },
            { n: 2, sel: 'main button', text: 'เพิ่มวัน' },
            { n: 3, sel: 'main h2, main h3', text: 'เวลายืดหยุ่น', card: true },
        ],
    },
    'settings-kiosk': {
        url: '/admin/settings?tab=kiosk',
        clip: [MAIN],
        pad: 44,
        marks: [
            { n: 1, sel: 'main input[placeholder*="จอกลาง"]', at: 'left' },
            { n: 2, sel: 'main button', text: 'เพิ่มเครื่อง' },
            { n: 3, sel: 'main tbody tr' },
            { n: 4, sel: 'main label', text: 'เปิดการลงเวลาที่จอกลาง', at: 'left' },
            { n: 5, sel: 'main h2, main h3', text: 'ติดตั้งเครื่อง', card: true },
        ],
    },
    'settings-holidays': {
        url: '/admin/settings?tab=holidays',
        clip: [MAIN],
        clipHeight: 640,
        marks: [
            { n: 1, sel: 'main input[type=date]', at: 'tr' },
            { n: 2, sel: 'main button', text: 'เพิ่ม' },
        ],
    },
    'settings-leave': {
        url: '/admin/settings?tab=leave',
        clip: [MAIN],
        marks: [
            { n: 1, sel: 'main button', text: 'เพิ่มประเภทลา' },
            { n: 2, sel: 'main tbody button', text: 'แก้ไข' },
            { n: 3, sel: 'main button', text: 'ข้าราชการ', last: true },
            { n: 4, sel: 'main tbody input', at: 'left' },
            { n: 5, sel: 'main button', text: 'บันทึกนโยบาย' },
        ],
    },
    'settings-api': {
        url: '/admin/settings?tab=api',
        clip: [MAIN],
        marks: [
            { n: 1, sel: 'main button', text: 'สร้าง token' },
            { n: 2, sel: 'main dl', nth: 1, at: 'left' },
            { n: 3, sel: 'main input[aria-label="ตัวอย่างคำสั่ง curl"]' },
        ],
    },
};

// ---------- ข้อมูลจากฐาน ----------
const tinker = (php) => {
    const out = execFileSync('php', ['artisan', 'tinker', '--execute', php], { cwd: ROOT, encoding: 'utf8' });
    return JSON.parse(out.slice(out.search(/[[{"]/)));
};
// ชื่อและรหัสลงเวลาของบุคลากรจริง (ไม่รวมผู้ใช้ตัวอย่าง) ไว้เบลอ
const people = () => tinker("echo json_encode(App\\Models\\User::query()->where(fn($q)=>$q->where('email','not like','mock%@libwork.test')->orWhereNull('email'))->get()->map(fn($u)=>['name'=>trim($u->first_name.' '.$u->last_name),'code'=>(string)$u->employee_code]));");
// เครื่อง kiosk ตัวอย่าง: ลงทะเบียนใหม่ทุกครั้งเพื่อได้ token
const kioskToken = () => tinker("$d = App\\Models\\KioskDevice::query()->firstOrCreate(['name'=>'จอชั้น 1 (ตัวอย่าง)'],['is_active'=>true]); $d->forceFill(['is_active'=>true,'last_seen_at'=>now()])->save(); echo json_encode($d->register());");

// ---------- ตัวช่วยบนหน้า ----------
/** เบลอชื่อ อีเมล รหัสลงเวลาจริงทุกจุด + รูป/อักษรย่อในแถวเดียวกัน · เปลี่ยน localhost เป็นที่อยู่จริง */
async function cleanPage(page, list) {
    await page.evaluate((list, BASE, REAL_URL) => {
        const names = list.map((p) => p.name).filter(Boolean);
        const codes = new Set(list.map((p) => p.code).filter((c) => c && c.length >= 3));
        const email = /[\w.+-]+@(?!libwork\.test)[\w-]+\.[\w.]+/;
        const wrap = (node, start, len) => {
            const target = node.splitText(start);
            target.splitText(len);
            const span = document.createElement('span');
            span.style.cssText = 'filter: blur(5px); user-select: none;';
            span.dataset.blurred = '1';
            target.replaceWith(span);
            span.appendChild(target);
        };
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        const nodes = [];
        while (walker.nextNode()) nodes.push(walker.currentNode);
        for (const node of nodes) {
            if (node.parentElement?.closest('[data-blurred], script, style')) continue;
            if (node.nodeValue.includes(BASE)) node.nodeValue = node.nodeValue.replaceAll(BASE, REAL_URL);
            const v = node.nodeValue;
            const name = names.find((n) => v.includes(n));
            if (name) { wrap(node, v.indexOf(name), name.length); continue; }
            const m = v.match(email);
            if (m) { wrap(node, m.index, m[0].length); continue; }
            if (codes.has(v.trim())) wrap(node, v.indexOf(v.trim()), v.trim().length);
        }
        document.querySelectorAll('input').forEach((i) => { if (i.value.includes(BASE)) i.value = i.value.replaceAll(BASE, REAL_URL); });
        // รูปลงเวลาและอักษรย่อในแถว/กล่องที่มีชื่อถูกเบลอ
        document.querySelectorAll('[data-blurred]').forEach((s) => {
            const row = s.closest('tr, li, [role=option]') ?? s.parentElement?.parentElement;
            row?.querySelectorAll('img[src*="photos/attendance"], .rounded-full').forEach((el) => {
                if (el.tagName === 'IMG' || el.textContent.trim().length <= 3) el.style.filter = 'blur(5px)';
            });
        });
        document.querySelectorAll('img[src*="photos/attendance"]').forEach((img) => {
            if (img.closest('tr')?.querySelector('[data-blurred]')) img.style.filter = 'blur(6px)';
        });
        document.querySelectorAll('nav .rounded-full.bg-navy-700').forEach((el) => (el.style.filter = 'blur(4px)'));
    }, list, BASE, REAL_URL);
}

async function keepRows(page, [sel, keep]) {
    await page.evaluate((sel, keep) => {
        [...document.querySelectorAll(sel)].forEach((r, i) => { if (i >= keep) r.style.display = 'none'; });
        // ซ่อนแบ่งหน้าที่ไม่ตรงกับแถวที่เหลือ
        document.querySelectorAll('main nav[aria-label*="หน้า"]').forEach((n) => (n.style.display = 'none'));
    }, sel, keep);
}

/** วาดกรอบเหลือง + วงกลมเลขบนจุดที่อ้างถึง */
async function drawMarks(page, marks) {
    await page.evaluate((marks) => {
        const find = ({ sel, text, nth = 0, last }) => {
            const all = [...document.querySelectorAll(sel)].filter((el) => el.offsetParent !== null && (!text || el.textContent.trim().includes(text)));
            return last ? all.at(-1) : all[nth];
        };
        for (const m of marks) {
            let el = find(m);
            if (el && m.card) el = el.closest('.card, section') ?? el;
            if (!el) {
                console.warn(`ไม่พบจุดที่ ${m.n}: ${m.sel} ${m.text ?? ''}`);
                continue;
            }
            const r = el.getBoundingClientRect();
            const x = r.left + scrollX;
            const y = r.top + scrollY;
            const box = document.createElement('div');
            box.style.cssText = `position:absolute;z-index:9999;pointer-events:none;left:${x - 4}px;top:${y - 4}px;width:${r.width + 8}px;height:${r.height + 8}px;border:3px solid #F5B700;border-radius:12px;box-shadow:0 0 0 2px #fff;`;
            const dot = document.createElement('div');
            dot.textContent = m.n;
            const dx = m.at === 'left' ? x - 44 : m.at === 'tr' ? x + r.width - 12 : x - 16;
            const dy = m.at === 'left' ? y + r.height / 2 - 14 : y - 16;
            dot.style.cssText = `position:absolute;z-index:10000;pointer-events:none;left:${dx}px;top:${dy}px;width:28px;height:28px;border-radius:999px;background:#F5B700;color:#000;font:700 16px/28px Anuphan,sans-serif;text-align:center;box-shadow:0 0 0 3px #fff,0 2px 6px rgba(15,30,58,.35);`;
            document.body.append(box, dot);
        }
    }, marks);
}

async function clipOf(page, selectors, maxHeight, pad = 22) {
    const rect = await page.evaluate((selectors) => {
        const rs = selectors.map((s) => document.querySelector(s)?.getBoundingClientRect()).filter(Boolean);
        const left = Math.min(...rs.map((r) => r.left));
        const top = Math.min(...rs.map((r) => r.top));
        const right = Math.max(...rs.map((r) => r.right));
        const bottom = Math.max(...rs.map((r) => r.bottom));
        return { x: left + scrollX, y: top + scrollY, width: right - left, height: bottom - top };
    }, selectors);
    return {
        x: Math.max(0, rect.x - pad),
        y: Math.max(0, rect.y - pad),
        width: rect.width + pad * 2,
        height: Math.min(rect.height, maxHeight ?? Infinity) + pad * 2,
    };
}

async function shoot(page, name, shot, list) {
    try {
        await shootOnce(page, name, shot, list);
    } catch (e) {
        process.exitCode = 1;
        console.error(`✗ ${name}: ${e.message.split('\n')[0]}`);
    }
}

async function shootOnce(page, name, shot, list) {
    await page.setViewport({ width: 1440, height: shot.height ?? 1000, deviceScaleFactor: 1.5 });
    await page.goto(BASE + shot.url, { waitUntil: 'networkidle0' });
    await page.addStyleTag({ content: '*{transition:none!important;animation:none!important}[class*="toast"]{display:none!important}' });
    await wait(400);
    if (shot.keepRows) await keepRows(page, shot.keepRows);
    if (shot.prepare) await shot.prepare(page);
    await wait(300);
    await page.evaluate(() => document.activeElement?.blur());
    await cleanPage(page, list);
    await drawMarks(page, shot.marks ?? []);
    const clip = await clipOf(page, shot.clip, shot.clipHeight, shot.pad); // pad = เผื่อที่ให้วงกลมเลขที่ยื่นออกนอกกรอบ
    await page.screenshot({ path: `${OUT}/${name}.png`, clip, captureBeyondViewport: true });
    console.log(`✓ ${name}.png`);
}

// ---------- เริ่ม ----------
const only = process.argv.slice(2);
const wanted = Object.entries(SHOTS).filter(([name]) => !only.length || only.includes(name));
const list = people();
mkdirSync(OUT, { recursive: true });

const browser = await puppeteer.launch({
    executablePath: CHROME,
    headless: true,
    // กล้องจำลองสำหรับภาพจอ kiosk
    args: ['--lang=th-TH', '--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream'],
});
const newPage = async (context) => {
    const page = await context.newPage();
    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
    page.on('console', (m) => m.type() === 'warn' && console.warn('  ', m.text()));
    return page;
};

// 1) ภาพที่ไม่ต้อง login
const guest = await newPage(await browser.createBrowserContext());
for (const [name, shot] of wanted.filter(([, s]) => s.guest)) await shoot(guest, name, shot, list);

// 2) ภาพจอ kiosk (ใช้ token เครื่องตัวอย่าง)
for (const [name, shot] of wanted.filter(([, s]) => s.kiosk)) {
    const token = kioskToken();
    const page = await newPage(await browser.createBrowserContext());
    await page.evaluateOnNewDocument((t) => localStorage.setItem('libwork.kiosk.token', JSON.stringify(t)), token);
    await shoot(page, name, shot, list);
}

// 3) ภาพหลัง login (ผ่านหน้าจริง)
const rest = wanted.filter(([, s]) => !s.guest && !s.kiosk);
if (rest.length) {
    const page = await newPage(browser.defaultBrowserContext());
    await page.setViewport({ width: 1440, height: 1000 });
    await page.goto(`${BASE}/login`, { waitUntil: 'networkidle0' });
    await page.type('input[type=email]', EMAIL);
    await page.type('input[type=password]', PASSWORD);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.keyboard.press('Enter')]);
    for (const [name, shot] of rest) await shoot(page, name, shot, list);
}

await browser.close();
