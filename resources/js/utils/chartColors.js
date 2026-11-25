// สีกราฟ (แท็บกราฟหน้าสรุปภาพรวม) · ตรวจด้วย dataviz validate_palette แล้ว (ตาบอดสี/แยกกันออก ผ่าน)
// สีอ่อน (เขียว/เหลือง) ตัดกับพื้นขาวไม่ถึง 3:1 → ทุกกราฟต้องมีตัวเลขกำกับใน legend / ปลายแท่ง และมีแท็บตารางเสมอ
// ตัวอักษรไม่ใช้สีกราฟ ใช้ ink / muted ตามธีม สีอยู่ที่จุดหรือแท่งข้าง ๆ เท่านั้น

/** สถานะการมาปฏิบัติงาน (ใกล้เคียง badge: มา เขียว, ลา น้ำเงิน, ไปราชการ เหลือง, ไม่ลงเวลา แดง) */
export const STATUS_COLORS = {
    present: '#1baf7a',
    leave: '#2a78d6',
    duty: '#eda100',
    absent: '#c62828',
};

/** ประเภทลา (อื่นๆ = เทาตามหลัก "Other") */
export const LEAVE_COLORS = {
    sick: '#2a78d6',
    personal: '#eb6834',
    vacation: '#1baf7a',
    other: '#8a97b5',
};

/** กราฟชุดเดียว (เทียบกลุ่มงาน / อันดับ / รายเดือนแบบค่าเดียว) */
export const SINGLE_COLOR = '#2c4a83'; // navy-600

export const GRID_COLOR = '#dfe5f0'; // line

/** ตัวเลข: จำนวนเต็มแสดงตรง ๆ ทศนิยมแสดง 1 ตำแหน่ง มีคอมม่าหลักพัน */
export const num = (n) => Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 1 });

/** นาที → h:mm */
export const hm = (minutes) => `${Math.floor(minutes / 60)}:${String(Math.round(minutes % 60)).padStart(2, '0')}`;

/** ขีดแกน y แบบตัวเลขกลม ๆ (0, 50, 100 …) ไม่เกิน ~5 ขีด */
export function niceTicks(max, count = 4) {
    if (!max || max <= 0) return [0, 1];
    const raw = max / count;
    const mag = 10 ** Math.floor(Math.log10(raw));
    const step = [1, 2, 2.5, 5, 10].map((m) => m * mag).find((s) => s >= raw);
    const top = Math.ceil(max / step) * step;
    const ticks = [];
    for (let v = 0; v <= top + step / 2; v += step) ticks.push(Math.round(v * 100) / 100);
    return ticks;
}
