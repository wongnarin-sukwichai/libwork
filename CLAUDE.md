# LibWork — ระบบลงเวลาปฏิบัติงาน

ระบบลงเวลาปฏิบัติงาน (ปกติ + OT), วันลา, ปฏิทิน และรายงาน ของสำนักวิทยบริการ มหาวิทยาลัยมหาสารคาม
เขียนใหม่แทนระบบเดิม `c:\xampp\htdocs\worktime-server` (Laravel 10 + Vue SPA, ฐานข้อมูล `worktime_db`)
ผู้ใช้สื่อสารภาษาไทย · ทุกการตัดสินใจคุยกันก่อนลงมือ (ผู้ใช้ไม่ชอบให้ทำไปก่อนแล้วค่อยบอก)

## สถานะล่าสุด (อัปเดต 2026-12-28)

| เฟส | สถานะ | ขอบเขต |
|---|---|---|
| 1 พื้นฐาน | ✅ | login อีเมล + รหัสผ่าน (ตัด Google แล้ว), role, สมาชิก, กลุ่มงาน + ย้ายพร้อมวันที่มีผล, ประเภทบุคลากร, ตั้งค่า, นำเข้าข้อมูลเดิม |
| 2 ลงเวลา | ✅ | kiosk C3 (ลงทะเบียนเครื่อง, ออฟไลน์, แถบสถานะ), รูปแบบเวลา + วันพิเศษ, คำนวณชั่วโมง, หน้าแรก HR รายวัน, แก้เวลาพร้อมประวัติ, หน้า member |
| 2b ลงเวลาผ่านมือถือ | ⬜ ยังไม่ทำ | **ต้องมี HTTPS** (กล้อง/GPS ใช้ไม่ได้บน http://IP ต้องคุยใหม่ก่อนทำ) · ปิดเป็นค่าเริ่มต้น, จำกัด IP และ/หรือพิกัด (geofence), บังคับเซลฟี่, อนุญาตรายคน (`users.mobile_checkin` มีแล้ว), แท็บตั้งค่า "ลงเวลาผ่านมือถือ" ยังเป็น soon |
| 3 วันลา | ✅ | ประเภทลา, นโยบายตามประเภทบุคลากร, วันหยุด, ยอดคงเหลือ, ยอดยกมาปีงบ (ร่าง → ตรวจ → ยืนยัน), บันทึกวันลา, ปฏิทิน, หน้าแรกสาธารณะ |
| 4 รายงาน | ✅ | PDF รายวัน (A4 แนวตั้ง), Excel, รายบุคคล + PDF/Excel, สรุปภาพรวมทุกคนช่วงวันที่อิสระ + PDF (A4 แนวนอน)/Excel, ตรวจสอบรายการและปิดงวดรายเดือน (ล็อกข้อมูล, เมนู "ตรวจสอบรายการ") |
| 5 API + ติดตั้ง | ✅ (คู่มือติดตั้งเซิร์ฟเวอร์: ผู้ใช้บอกไม่ต้องทำ 22 ธ.ค.) | เมนู "สถิติ" + API `GET /api/stats/summary` (token ที่ admin สร้างในแท็บ "API token") ✅ · ฝั่ง LibBoard ยังไม่ได้ต่อ · คู่มือติดตั้งบน golden (nginx `listen 8083`, firewall, cron, Chrome kiosk mode + flag กล้อง) |

- **รอบ 22 ธ.ค. 2569 (commit 89d23f9):** เปลี่ยนเป็นใช้ผ่าน `http://202.28.32.99:8083` ไม่ใช้โดเมน (กัน DNS มหาวิทยาลัยล่ม) · ตัด Google login ทั้งหมด (Socialite, `GoogleController`, route, ค่า `login.google`/`login.password`, คอลัมน์ `google_id`/`avatar` ลบด้วย migration 2026_12_22) · login อีเมล + รหัสผ่านใช้ได้เสมอ · admin ตั้ง/รีเซ็ตรหัสในฟอร์มสมาชิก (เว้นว่าง = ไม่เปลี่ยน, ต้องมีอีเมล, ≥ 8 ตัว) + ป้าย "ยังไม่ตั้งรหัสผ่าน" · ผู้ใช้เปลี่ยนเองที่ไอคอนกุญแจท้าย sidebar (`Components/PasswordModal.vue`, `PUT /me/password` ต้องใส่รหัสเดิม)
- **รอบ 22 ธ.ค. 2569 (ต่อ, commit 89d23f9):** เมนู "สถิติ" `/staff/stats` (staff+admin, `Pages/Staff/Stats.vue`) + API `GET /api/stats/summary?fy=` (`routes/api.php`, `StatsController`) ข้อมูลจาก `Support/StatsReport` (แคช 5 นาที) ตามปีงบ: ก. วันนี้ ข. วันลาแยกประเภทรายเดือน ค. สาย/OT รายเดือน ง. แยกกลุ่มงาน (เฉลี่ยต่อคน) จ. จำนวนบุคลากรแยกประเภท/กลุ่มงาน · **ยอดรวมเท่านั้น ห้ามใส่ชื่อ/อีเมล/รูป** (มีเทสต์ตรวจ) · token: `Support/ApiToken` เก็บ sha256 ใน settings (`api.stats_token_*`) มีทีละ 1 อัน แสดงครั้งเดียวตอนสร้าง (flash `api_token`) · ปุ่มคัดลอกใช้ execCommand เพราะ http ไม่มี clipboard API · ทางลัดทดสอบเพิ่มปุ่ม member (เลือก member ที่มีข้อมูลลงเวลามากสุด 60 วัน) · **รหัสผ่านตั้งต้น = รหัสลงเวลา** (`php artisan libwork:init-passwords` เฉพาะคนที่ยังไม่มีรหัส, สมาชิกใหม่ที่เว้นช่องรหัส) รันกับฐานในเครื่องแล้ว 55 คน (34 คนไม่มีอีเมล login ไม่ได้, 4 คนไม่มีรหัสลงเวลา) · admin หลัก `wongnarin.s@msu.ac.th` / `w123` (`AdminSeeder` รันเดี่ยวได้ ยกบัญชีเดิมเป็น admin ไม่ทับรหัสที่เปลี่ยนแล้ว · `DatabaseSeeder` ทั้งชุดรันซ้ำไม่ได้: holidays ซ้ำ) รันกับฐานในเครื่องแล้ว
- **เมนู "คู่มือ" (ยังไม่ commit) `/staff/manual?book=staff|admin`** ในโมดูล "หน้าหลัก" · 2 เล่ม: `resources/docs/staff-manual.md` (staff+admin: เริ่มต้น, รายวัน, วันลา, รายบุคคล/สรุป/สถิติ, สะสมวันลา, ปิดงวด, kiosk, แก้ปัญหา) และ `admin-manual.md` (admin เท่านั้น 403: บทบาท, สมาชิก/รหัสผ่าน, ตั้งค่าทุกแท็บ, kiosk + Chrome flag, API, ปลดล็อก, เซิร์ฟเวอร์ (โครงร่าง รอคู่มือติดตั้ง), แก้ปัญหา) · admin เห็น 2 แท็บ · `Admin/ManualController` แปลงด้วย `Str::markdown` escape HTML ดิบ · แก้ไฟล์แล้วเห็นทันทีไม่ต้อง build · สไตล์ `.manual` ท้าย app.css · **แก้หน้าจอ/กติกาแล้วต้องแก้คู่มือตาม**
  - **รูปแบบใหม่ (ผู้ใช้บอกว่าแบบเดิมตัวหนังสือเยอะ ไม่มีรูป):** แสดงทีละหัวข้อ (`#sec-N`) · หน้าแรก = ข้อความก่อน `##` แรก + การ์ด `:::tasks` (`- ไอคอน | ชื่องาน | sec-N | คำอธิบาย`) + ทุกหัวข้อ · `:::tip` / `:::warn` / `:::more หัวข้อ` (ซ้อนกันไม่ได้) · ขั้นตอน `1.` = วงกลมเหลือง ตรงกับเลขบนภาพ · ภาพบรรทัดเดียว → กรอบ + คำบรรยาย (alt) + กดเปิดเต็ม แสดงกว้าง = ขนาดไฟล์/1.5 · เนื้อหาสั้น รายละเอียดใส่ `:::more`
  - **ภาพหน้าจอ:** `node scripts/manual-shots.mjs [ชื่อ]` (puppeteer-core + Chrome ในเครื่อง, login ผ่านหน้าจริงด้วย env `MANUAL_EMAIL` / `MANUAL_PASSWORD` (บัญชี admin, ไม่เก็บรหัสในไฟล์)) → `public/img/manual/*.png` · **เบลอชื่อจริงทุกจุด + รูปลงเวลา (ผู้ใช้เลือก)** ผู้ใช้ mock ไม่เบลอ · กำหนดภาพใน `SHOTS` (clip, marks `{n, sel, text, at:'left'}`, prepare, pad) · ใช้ข้อมูล `libwork:mock 2026-12-21` (ลบไปแล้ว ถ่ายใหม่ต้องรันก่อน แล้ว `--clean` + ลบเครื่อง kiosk ตัวอย่างที่สคริปต์สร้างหลังถ่ายเสร็จ) · ต้องเปิดดูภาพทุกครั้งว่าเลขไม่ทับปุ่ม
  - สถานะ (22 ธ.ค.): **ทั้ง 2 เล่มเป็นแบบใหม่ครบทุกหัวข้อแล้ว** ภาพ 28 ไฟล์ · ฟอนต์ 15px เท่าเมนู sidebar (ผู้ใช้ขอ) · ตัวเลขในคู่มือต้องตรงกับ marks ใน SHOTS · สคริปต์สร้างเครื่อง kiosk จอชั้น 1 (ตัวอย่าง) ในฐานในเครื่อง (ลงทะเบียนใหม่ทุกครั้งที่รัน) · `puppeteer-core` เป็น devDependency · รอผู้ใช้ตรวจ
- เทสต์: 76 ข้อผ่านทั้งหมด (`php artisan test`) · `npm run build` ผ่าน
- git: branch main · งานรอบ 24 และ 25 พ.ย. commit แล้ว (ยังไม่ push) · commit/push เมื่อผู้ใช้สั่งเท่านั้น
- **รอบ 25 พ.ย. 2569:** แก้ toast ขึ้นซ้ำ 2 อันตอน login (state/listener ของ `FlashToast` อยู่ระดับ module) · หน้าสรุปภาพรวมเพิ่มแท็บ ตาราง | กราฟ: กราฟแรก = วันลาป่วย/กิจ/พักผ่อน/ไปราชการ เทียบรายเดือน (แท่งเรียงกัน + ตารางตัวเลขใต้กราฟ), donut สัดส่วนวันทำการ, donut วันลาแยกประเภท, แนวโน้มรายเดือน (วันปฏิบัติงาน/สาย/OT, แสดงเมื่อ > 1 เดือน), เทียบกลุ่มงาน (เฉลี่ยต่อคน), อันดับ 10 คน · มี animation · ผู้ใช้จะนำกราฟไปเสนอ HR
- **กราฟยังไม่ได้ดูด้วยตา** (ไม่มีเบราว์เซอร์) และข้อมูลจริงยังมีวันลาน้อย กราฟเกือบว่าง · ยังไม่ได้ถามว่าจะใส่ลา "อื่นๆ" ในกราฟรายเดือนไหม
- **รอบ 24 พ.ย. 2569 (ปรับตาม feedback หลังลองใช้):** login เป็น modal + ปุ่มทางลัดทดสอบ, โลโก้ MSU (แถบหัว/kiosk/หน้ารายวัน/PDF), sidebar แบ่งโมดูล (หน้าหลัก / ระบบ = admin), สมาชิกเป็น admin เท่านั้น, fade เปลี่ยนหน้า/แท็บ, สีสถานะชุดเดียว (`statusTones.js`), การ์ดรายวัน 7 ใบ (OT 3 ใบ), autocomplete เลือกคน, หน้าสรุปภาพรวม, บันทึกลาจากหน้ารายวัน + เมนู "ประวัติวันลา", ลาครึ่งวันคิดสาย/ออกก่อนจากครึ่งที่ทำงาน, เวลายืดหยุ่นรายคน, เปลี่ยนชื่อเมนู "สะสมวันลา" / "ตรวจสอบรายการ"
- **ยังไม่ได้ดูด้วยตา:** หน้าตา modal บันทึกลา, การ์ดเวลายืดหยุ่นในตั้งค่า, PDF ที่มีโลโก้ (เครื่องนี้ไม่มีตัวแปลง PDF เป็นภาพ) → ให้ผู้ใช้เปิดดูแล้วแจ้ง
- **ตกลง 22 ธ.ค. 2569:** หน้าสรุปภาพรวม **ไม่นับ** "ลาครึ่งวันแต่ไม่มาอีกครึ่ง" เป็นไม่ลงเวลา 0.5 วันเอง (HR แก้ใบลาเป็นเต็มวัน หน้าตรวจสอบรายการเตือนอยู่แล้ว) · PDF/Excel รายงานประจำวันใช้หัวคอลัมน์ "ชม. สะสม" ตรงกับเว็บแล้ว (รายบุคคลยังเป็น "ชม." ทั้งเว็บและ PDF) · ลงเวลาผ่านมือถือ (เฟส 2b) ระงับไว้ก่อน · ต่อ LibBoard ผู้ใช้ทำฝั่ง LibBoard เอง · ที่อาจขอต่อ: หน้าอื่นที่เปลี่ยนเดือน/ช่วงในหน้าเดิมยังไม่ fade
- **ขึ้น host แล้ว (22 ธ.ค. 2569)** `http://202.28.32.99:8083` บน golden (`~/docker-larvuevite`, docker-compose v1.29.2, โค้ดที่ `src/libwork_new` ผ่าน git pull)
  - nginx: เพิ่มบล็อก `server { listen 8083; root /var/www/html/libwork_new/public; ... }` ท้าย `.docker/nginx/default.conf` แล้ว `docker exec nginx nginx -t && docker exec nginx nginx -s reload` (ไม่ได้สร้าง container ใหม่: container nginx เปิดพอร์ต 8080-8084 ไว้แล้วตั้งแต่แรก) · สำรองไว้ที่ `~/nginx-backup-20261222`
  - **ห้าม `docker-compose up` ทุกรูปแบบบนเครื่องนี้:** compose ไม่ตรงกับของจริง (nginx: image ตัวที่รันอยู่ ≠ tag `docker-larvuevite_nginx`, พอร์ตในไฟล์ไม่ครบ · mysql: ตัวจริงชื่อ `bb899fee8cdc_mysql` จากบั๊ก v1 ถ้า up จะได้ mysql 2 ตัวใช้ data dir เดียวกัน) ใช้ `docker-compose run --rm [--no-deps] <service> ...` เท่านั้น
  - build: `docker-compose run --rm --no-deps composer install --no-dev --optimize-autoloader` · `docker-compose run --rm npm_v22 ci` · `docker-compose run --rm npm_v22 run build` (service `npm` = Node 18 ใช้กับ Vite 7 ไม่ได้)
  - artisan: `docker-compose run --rm artisan key:generate|migrate --force|optimize:clear` ได้ (container นี้ mount `src/libwork_new` ที่ `/var/www/html`) · **`optimize`/`config:cache`/`storage:link` ต้องใช้ `docker exec -u laravel -w /var/www/html/libwork_new php php artisan ...`** (container artisan เห็นโปรเจกต์ที่ `/var/www/html` path ในแคชจะผิด)
  - `.env`: production, debug false, `DB_HOST=mysql`, DB user แยก `libwork` (สิทธิ์เฉพาะ `libwork_db`), `LOG_STACK=daily`
  - พอร์ตที่เปิดอยู่บนเครื่อง: 80/443/8080/8083 ใช้งาน, 8081/8082/8084 ว่าง, **81 phpMyAdmin และ 3306 mysql เปิดสู่ภายนอก** (ยังไม่ได้ตรวจจากนอกมหาวิทยาลัย ปิดต้องวางแผนแยก)
  - **`.env.example` ใน GitHub (ประวัติ commit 89d23f9) มี `ADMIN_PASSWORD=w123`** → ผู้ใช้ต้องเปลี่ยนรหัส admin บน host · ลบบรรทัด ADMIN ออกจาก `.env.example` แล้ว และ `AdminSeeder` ไม่มีค่าตั้งต้นในโค้ดแล้ว (ไม่ตั้ง `ADMIN_PASSWORD` = สุ่มรหัส 16 ตัวแสดงบนจอครั้งเดียว) (22 ธ.ค., ยังไม่ commit)
- **ทำต่อครั้งหน้า:** ตั้งเครื่อง kiosk ให้ใช้ `http://202.28.32.99:8083` (Chrome flag กล้อง, ลงทะเบียนเครื่อง ใน Chrome ปกติ) · ค้างหลังติดตั้ง: สร้าง API token ใหม่, เพิ่ม admin สำรอง, เปลี่ยนรหัส admin · **ตอนเปิดใช้จริงต้องเตือนผู้ใช้:** ที่เครื่อง kiosk สร้าง shortcut `chrome.exe --kiosk http://202.28.32.99:8083/kiosk` (ไม่ใช่ไฟล์ .url ที่ใส่ --kiosk ไม่ได้) แล้ววางใน `shell:startup` (ผู้ใช้ขอ 23 ธ.ค.)
- **รอบ 23 ธ.ค. 2569 (commit 2ae970b):** login สำเร็จขึ้น toast "เข้าสู่ระบบแล้ว ยินดีต้อนรับคุณ{first_name}" (`LoginController::store`, เทสต์ใน AuthTest) · ขึ้น host ต้องใช้แค่ `LoginController.php` แล้ว `docker exec ... php artisan optimize` · ผู้ใช้ปิดเรื่อง toast ไม่ขึ้น และข้อเสนอ fade แล้ว
- **รอบ 28 ธ.ค. 2569 (commit 1b7382f):** kiosk แบบโหมดค้าง: กดเข้า/ออกแล้วค้าง คนถัดไปกรอกรหัส + Enter · ปุ่มใหญ่อยู่บน ช่องรหัสอยู่ล่าง ปุ่มที่เลือก + กรอบช่องรหัสเป็นสีสถานะ: เข้า = น้ำเงิน navy-700 ออก = เหลือง sun-500 ปุ่มที่ไม่ได้เลือก = สีจางของตัวเอง (OT ด้วย · ผู้ใช้เลือก "แบบ B" จาก 6 แบบ · ลองเหลือง/ดำ, ส้ม, เขียว และแถบ "ตอนนี้กำลัง" แล้วไม่เอา) · พื้นหลังไล่สีจางมากจากขวาไปซ้ายตามสถานะ (ฟ้า/ครีม → ขาว) ผู้ใช้ปรับความจางเองที่ค่าคงที่ `BG` ต้นไฟล์ `Kiosk/Index.vue` · "ล่าสุด" เป็น badge น้ำเงิน · ไม่สลับตามเวลา (ผู้ใช้เลือก) กลับเป็น "เข้า" เมื่อเปิดหน้าใหม่/ขึ้นวันใหม่/เปลี่ยนแบบเครื่อง · `kiosk_devices.mode` normal|ot|both (ตั้งค่า › เครื่อง kiosk, เครื่องเดิม = both) จอเปลี่ยนตามใน 30 วิ · เซิร์ฟเวอร์ไม่ปฏิเสธ action ที่ไม่ตรง mode โดยตั้งใจ (กันคิวออฟไลน์หาย) · เทสต์ 78 ข้อผ่าน
  - fade: กดสลับเข้า/ออก = ปุ่ม + ช่องรหัส fade 450ms (`punchPanel.animate` ใน `select()`, นาฬิกา/กล้องไม่กะพริบ) · แถบผลลัพธ์ใช้ `<Transition>` 300ms · ผู้ใช้ตรวจ fade แล้ว
  - ตัดสิทธิ์ OT รายคนออก (ช่องติ๊ก/คอลัมน์ในหน้าสมาชิก และการตรวจใน `AttendanceService::punch`)
  - **ขึ้น host (ยังไม่ยืนยันว่าทำแล้ว ให้ถามผู้ใช้):** ผู้ใช้อัปโหลดทับเองเป็นโฟลเดอร์ `app`, `routes`, `resources`, `database/migrations`, `public/img/manual` (ห้าม `public` ทั้งก้อน เพราะมี `public/hot` จาก `npm run dev`, ห้าม `.env`, `storage`) → `migrate --force` → npm_v22 build → `optimize` → Ctrl+F5 ที่ kiosk → เลือก "ใช้ลงเวลา" ของแต่ละเครื่อง
  - ผู้ใช้ commit งานรอบนี้เองแล้ว (1b7382f)
- **รอบ 30 ธ.ค. 2569 (ยังไม่ commit):** หน้าสมาชิกมี 2 แท็บ ใช้งานอยู่ | ระงับ / พ้นสภาพ (`?status=inactive`, `User::scopeCurrent`) · ระงับต้องเลือกวันทำงานวันสุดท้าย → เก็บเป็น `end_date` (เปิดใช้งานกลับ = ล้าง `end_date` ที่ผ่านแล้ว) · รายวัน/สรุปภาพรวม/ตรวจสอบรายการแสดงคนที่ระงับถึง `end_date` (`User::scopeReportable`) รายบุคคลหยุดนับที่ `end_date` · admin ลบถาวรได้เฉพาะคนที่ระงับแล้ว (ผู้ใช้กำหนด) ลบข้อมูลลงเวลา/รูป/ใบลาทั้งหมด ถ้ามีประวัติต้องพิมพ์ชื่อยืนยัน · ภาพ `members.png` ในคู่มือยังเป็นหน้าจอเก่า
- Mockup ที่อนุมัติแล้ว (ธีม A3 + Kiosk C3, 15 หน้า): https://claude.ai/artifact/DQE7YqBaqsAAzCDCUggPvP — ใช้เป็นแบบเมื่อสร้างหน้าใหม่

### งานที่ค้าง (ฝั่งผู้ใช้/HR ก่อนใช้จริง)
- กรอกยอดลาพักผ่อนสะสมเริ่มต้นของทุกคน (เมนู สะสมวันลา, ปีงบ 2570 ร่างไว้แล้ว ยกมา = 0 ทุกคน) แล้วกดยืนยัน
- ตรวจนโยบายการลา (ค่าตั้งต้นเป็นตัวอย่างระเบียบข้าราชการ) และชื่อประเภทบุคลากร (เดาจากรหัสระบบเดิม)
- เพิ่มวันหยุดตามจันทรคติและวันหยุดชดเชย (seeder ใส่เฉพาะวันที่ตายตัวของปีงบ 2570)
- ~~ระงับ admin@libwork.test~~ ลบแล้ว (22 ธ.ค. 2569) · admin ตอนนี้มีคนเดียว `wongnarin.s@msu.ac.th` ควรเพิ่ม admin อีกคนบน host · กำหนด staff ตัวจริง (ทุกคนที่นำเข้าเป็น member)
- แม่บ้าน 5 คนย้ายเข้ากลุ่ม "เจ้าหน้าที่ทำความสะอาด" แล้ว (เดิมชื่อกลุ่ม "แม่บ้าน") เหลือบัญชี "ทดสอบระบบ" ที่ไม่มีกลุ่มงาน · มีอีเมลแค่ 22/56 คน (คนไม่มีอีเมลลงเวลาที่ kiosk ได้แต่ login ไม่ได้)
- admin ตั้งรหัสผ่านให้ทุกคนที่ต้อง login (หน้าสมาชิก) · คนไม่มีอีเมลต้องกรอกอีเมลก่อน
- เครื่อง kiosk: เปิด `chrome://flags/#unsafely-treat-insecure-origin-as-secure` ใส่ `http://202.28.32.99:8083` → Enabled (ไม่งั้นกล้องไม่ทำงานบน http) แล้วตั้ง Chrome kiosk mode เปิด `http://202.28.32.99:8083/kiosk` ตอน startup
- **ลบข้อมูลตัวอย่างออกจากฐานในเครื่องแล้ว (22 ธ.ค. 2569):** mock1–4 (`libwork:mock --clean`), `staff@libwork.test`, เครื่อง kiosk "จอชั้น 1 (ตัวอย่าง)" · ผู้ใช้จะ export ฐานนี้ไป host เอง · คำสั่ง `libwork:mock [date]` ยังอยู่ (รูปเป็นโลโก้ `mock-*.jpg`) ถ้าสร้างใหม่ต้อง `--clean` ก่อน export · **ลบ `admin@libwork.test` และบัญชี "ทดสอบระบบ" (id 43 จากระบบเดิม) แล้ว** ตามที่ผู้ใช้สั่ง · `libwork:import-legacy` รันซ้ำจะนำ "ทดสอบระบบ" กลับมา ต้องลบอีกครั้ง
- **ลบทางลัดทดสอบแล้ว (22 ธ.ค. 2569):** `DevLoginController`, route `/dev/login/{role}`, `dev_login`, ปุ่มใน `PublicLayout` · ทดสอบใน local ให้ login ผ่าน modal ตามปกติ

## ข้อตกลงกับผู้ใช้ (อย่ารื้อใหม่ ถ้าจะเปลี่ยนให้ถามก่อน)
- **ติดตั้ง (ตกลง 22 ธ.ค. 2569):** ใช้ผ่าน **`http://202.28.32.99:8083` อย่างเดียว ไม่ใช้โดเมน** (กัน DNS มหาวิทยาลัยล่ม · เซิร์ฟเวอร์อยู่อาคารเดียวกับเครื่อง kiosk) · เครื่องเดียวกับระบบเดิม (golden, nginx) รันที่ root ไม่มี sub-path · http ไม่เข้ารหัส ผู้ใช้ยอมรับแล้ว · ไม่มีเวอร์ชันไคลเอนต์ (ไม่ติดตั้ง XAMPP ที่ client)
- **Kiosk:** ช่องทางหลัก, ต่อสายแลนเข้าเซิร์ฟเวอร์ทาง IP · Chrome ต้องเปิด flag `unsafely-treat-insecure-origin-as-secure` ให้ IP:port กล้องจึงทำงาน · แม่บ้านเปิดเครื่องตอนเช้า ต้องใช้ง่าย · หน้าลงเวลาไม่แสดงป้ายล่วงเวลาพิเศษ
- **Login:** เป็น modal (`Components/LoginModal.vue`) เปิดจากปุ่มแถบหัว · `/login` = หน้าแรก + เปิด modal (`openLogin`) · **อีเมล + รหัสผ่านในฐานข้อมูลเท่านั้น** (ไม่ใช้ Google: callback เป็น IP ไม่ได้) · admin ตั้ง/รีเซ็ตรหัสให้ ผู้ใช้เปลี่ยนเองได้ · คนไม่มีอีเมลลงเวลาที่ kiosk ได้อย่างเดียว · role: admin, staff (= HR, ไม่มีสิทธิ์หน้าสมาชิก/ตั้งค่า), member
- **เวลาปกติ:** 08:30–16:30, ผ่อนผัน 5 นาที (นับเต็มเหมือนตรงเวลา), สายนับนาทีจาก 08:30, มาก่อนไม่นับ, หักพัก 12–13 น., นับไม่เกิน 16:30
- **เวลายืดหยุ่น (รายคน):** admin ติ๊ก `users.flex_time` ในหน้าสมาชิก · นับชั่วโมงจริงตั้งแต่ 08:30 (กฎหมาย) หักพัก · สาย = เข้าหลัง `flex.latest_start` (09:00) · ชม. สุทธิ < `flex.min_minutes` (420) = "ชม. ไม่ครบ" (เก็บใน early_leave_minutes) · นับได้ถึง latest+min+พัก (17:00) · OT ไม่ยืดหยุ่น · ตั้งค่าที่ แท็บรูปแบบเวลา
- **OT:** วันทำการ 16:30–20:00 เริ่มนับ 17:00 ปัดลงชั่วโมงเต็ม เพดาน 4 ชม. (ได้ 3) · วันหยุด 10:00–18:00 หักพัก เพดาน 7 · ล่วงเวลาพิเศษถึง 22:00 = OT ปกติ 3 + OT พิเศษ 2 (รายงานแยกคอลัมน์) กำหนดรายวันในปฏิทิน · ทุกค่าตั้งได้ในหลังบ้าน
- **วันลา:** HR บันทึกเอง ไม่มีอนุมัติ · บันทึกประจำวันจากหน้ารายวัน (ปุ่ม "บันทึกลา" ต่อแถว/บนหัว → `Components/LeaveModal.vue`, ส่ง `stay=1`) · เมนู "ประวัติวันลา" (`/staff/leaves`) ไว้ดู/แก้/ลบ/บันทึกล่วงหน้า · **ลาครึ่งวัน:** ครึ่งเช้า = นับสายจาก 13:00, ครึ่งบ่าย = ครบเวลาที่ 12:00 (`WorkCalculator` param `half`, บันทึก/แก้/ลบใบลาแล้ว `AttendanceService::recalculateRange`) · ลาครึ่งวันแล้วไม่มาอีกครึ่ง = HR แก้เป็นลาเต็มวันเอง (หน้าตรวจสอบรายการเตือน) · ปีงบประมาณ · ลาพักผ่อนสะสมได้: ยกมา + สิทธิ์ปีนี้ ≤ เพดาน (20 / 30 วันเมื่ออายุงาน ≥ 10 ปี) · ยอดยกมา HR ต้องตรวจก่อน member เห็น · member แจ้ง HR ตรวจสอบยอดได้ · ไปราชการไม่หักโควต้า
- **หน้าแรกสาธารณะ:** ปฏิทินวันลา (ไม่แสดง OT) ปุ่มเข้าสู่ระบบมุมขวาบน · แสดงแค่ "ลา"/"ไปราชการ" ไม่บอกประเภท (PDPA, เปิดได้ในตั้งค่า)
- **หน้าแรก HR:** ตารางรายวันจัดกลุ่มตามกลุ่มงาน (เหมือนระบบเดิม) + ปุ่ม PDF/Excel ทันที · กลุ่มงานย้อนหลังใช้กลุ่ม ณ วันนั้น
- **PDF ส่งหัวหน้าสำนัก:** A4 แนวตั้ง, รูปย่อ, badge เฉพาะสถานะผิดปกติ (มีเส้นขอบ พิมพ์ขาวดำได้), ช่องลงนามผู้รายงาน/ผู้ตรวจ · ระบบเดิมสร้าง PDF เป็นภาพ (67 MB) ระบบใหม่เป็นตัวอักษร (~100 KB)
- **รายบุคคล:** ช่วงวันที่อิสระ ใช้ทำรายงานนิสิตฝึกงานส่งคณะ (ช่องลงนาม ผู้ฝึกงาน/ผู้ควบคุม/หัวหน้าสำนัก)
- **ปิดงวดรายเดือน** แทนการตรวจใบลาทีละใบ · ไม่ย้ายข้อมูลลงเวลาเก่า (นำเข้าเฉพาะกลุ่มงาน/สมาชิก)

## ธีมและหน้าตา (A3 + C3)
- ฟอนต์ Anuphan (`@fontsource/anuphan` เก็บในเครื่อง) · ไอคอน `lucide-vue-next` ผ่าน `Components/Icon.vue` (เพิ่มไอคอนใหม่ที่ map ในไฟล์นั้น)
- สีใน `resources/css/app.css` (`@theme`): **navy-700 `#1E3A6E` เป็นโครง** (ป้ายหัวหน้า, เมนูที่เลือก, การ์ดรอง), **sun-500 `#F5B700` เป็นจุดเน้น** (ปุ่มหลัก, การ์ดแรก, แท่งกราฟชั่วโมงปกติ) ตัวอักษรบนเหลืองเป็นดำเสมอ, ink `#0F1E3A`, muted `#4B587C`, พื้น page `#F3F6FB`
- Sidebar **พื้นน้ำเงิน navy-700 ตัวขาว** (ผู้ใช้เปลี่ยนจากพื้นขาว 22 ธ.ค. 2569) · เมนูที่เลือก = `bg-white/15` ตัวหนา + ขีดเหลืองซ้าย (แบบ B, ผู้ใช้เลือกแทนพื้นเหลือง) ค่าคงที่ `ACTIVE` ใน `AppLayout.vue` · `AppMark tone="sun"` · ข้อความรอง `text-navy-300` · ไม่มีโลโก้ · ไม่ทำ dark mode (ผู้ใช้ตัดไอเดียทิ้งแล้ว อย่าเสนอซ้ำ) · หน้าสาธารณะ/kiosk แถบหัวน้ำเงิน + โลโก้ `public/img/logos/library.png` (MSU เหลือง-ขาว ใช้บนพื้นน้ำเงินเท่านั้น)
- ปฏิทิน (`CalendarBrowser`) เปลี่ยนเดือนแบบ fade หลังโหลดข้อมูลเดือนใหม่เสร็จ
- เปลี่ยนหน้าแบบ fade (`router.on("navigate")` ใน `app.js` เฉพาะเมื่อ component เปลี่ยน, เป้าหมาย `[data-page-content]`) · ในหน้าเดียวกันใช้ `Components/FadeSwap.vue` (ลูก element เดียว เปลี่ยนด้วย v-if หรือ :key) เช่น ตารางหน้าแรก HR, แท็บตั้งค่า · toast (`FlashToast`) มุมขวาบน แบบโปรเจกต์ sstoey: การ์ดขาว ไอคอนวงกลม หัวข้อ สำเร็จ/เกิดข้อผิดพลาด เลื่อนเข้าจากขวา ซ้อนได้ 4 อัน แถบนับถอยหลัง (สำเร็จ 4 วิ ผิดพลาด 6 วิ, hover หยุด) CSS `.toast-*` ท้าย app.css · ฟัง `router.on("success")` ข้อความซ้ำก็ขึ้น
- tone สถานะ: `late` ส้ม `orange-100` (เพื่อทราบ), `bad` แดงอ่อน (ไม่ได้ลงเวลาออก/เข้า), `absent` แดงเข้มตัวขาว (ไม่ได้ลงเวลา), `ot` (OT ปกติ) teal, `special` (ล่วงเวลาพิเศษ) ม่วง — ทั้งเว็บ (`statusTones.js`) และ PDF (`.b-ot`, `.b-special`)
- หน้าสรุปภาพรวมมีแท็บ ตาราง | กราฟ (`Components/charts/`: `DonutChart`, `BarList`, `MonthColumns`, `SummaryCharts`) วาด SVG เอง ไม่มีไลบรารี · สีใน `utils/chartColors.js` (ผ่าน validator ตาบอดสีแล้ว) · ข้อมูลรายเดือนจาก `SummaryReport` key `months` · กราฟอยู่เฉพาะหน้าเว็บ ไม่อยู่ใน PDF · animation: SVG ใช้ `utils/tween.js` (`useTween`, ปิดเองเมื่อ prefers-reduced-motion), `BarList` ใช้ CSS transition
- component ใช้ซ้ำ: `PersonPicker` (autocomplete เลือกบุคลากร, หน้ารายบุคคล), `Pager` (แบ่งหน้าฝั่งเบราว์เซอร์, หน้าปิดงวด 25/หน้า)
- เมนู "ยอดยกมาปีงบ" เปลี่ยนชื่อเป็น "สะสมวันลา" (URL เดิม `/staff/carry-over`) มีคอลัมน์ประเภทบุคลากร เรียงตามประเภทแล้วตามชื่อ · หน้าสมาชิกจัดกลุ่มตามกลุ่มงานแบบหน้ารายวัน (ไม่มีกลุ่มอยู่ท้าย, หัวกลุ่มแสดงจำนวนรวมทุกหน้า)
- หน้าแรก HR: แท็บเวลาปกติ การ์ด 7 ใบ (แยก ลา / ไปราชการ) · แท็บ OT 3 ใบ (มาปฏิบัติงาน (OT) / ล่วงเวลาพิเศษ / ไม่ได้ลงเวลาออก) เพราะแสดงเฉพาะคนที่มีรายการ OT · PDF สรุปตรงกัน · **การ์ดตัวเลข = `Components/StatCard.vue`** (พื้นขาว ขอบเส้น แถบสีซ้าย `STATUS_BARS` ใน `utils/statusTones.js` โทนเดียวกับ badge · ผู้ใช้เลือก 22 ธ.ค. ใช้ในหน้ารายวัน สรุปภาพรวม สถิติ · ลองแบบกระจก glassmorphism แล้วผู้ใช้ไม่เอา อย่าเสนอซ้ำ) · หน้าสถิติส่วน "วันนี้" = การ์ดเดียว "มาแล้ว X / Y คน" + แถบสัดส่วน (ลองกราฟเวลาเข้างานช่วงละ 15 นาทีแล้ว ผู้ใช้ไม่เอา) · ในตาราง "บันทึกลา" เป็นลิงก์ใต้ป้ายสถานะ (เฉพาะคนยังไม่มาหรือมาสาย) ปุ่มท้ายแถวเหลือ "เพิ่มเวลา/แก้ไขเวลา" อย่างเดียว · คอลัมน์ "ชม. สะสม" · ปุ่ม Excel เขียว `bg-excel` (`#217346`) ทุกหน้า · ปุ่ม PDF ใช้คำว่า "PDF"
- Kiosk C3: พื้นขาว, เข้า = น้ำเงิน navy-700, ออก = เหลือง sun-500 (เวลาปกติและ OT) ปุ่มที่ไม่ได้เลือกเป็นสีจางของตัวเอง, การ์ด "ล่าสุด" ขาวขอบเส้น
- สีสถานะ (`Components/StatusPill.vue`): ok เขียว, late ส้ม, bad แดง, leave ฟ้าอ่อน, duty เหลืองอ่อน, ot ม่วง (ม่วง `violet-700` = ล่วงเวลาพิเศษ)
- คลาสส่วนกลาง (`card`, `input`, `label`, `btn-primary`, `btn-navy`, `btn-outline`, `btn-ghost`, `pill`, `field-error`) ประกาศด้วย `@utility` เพราะ Tailwind v4 ไม่ให้ `@apply` คลาสใน `@layer components`
- การ์ด: `card` (มุม 18px + เงา) · ป้ายหัวหน้า: `rounded-[20px] bg-navy-700 text-white shadow-card`

## Stack และคำสั่ง
- Laravel 12 (PHP 8.2.4 XAMPP, ไม่มี ext-intl) + MariaDB `libwork_db` + Inertia v3 + Vue 3 `<script setup>` (JavaScript ไม่ใช้ TS) + Vite 7 + Tailwind v4 · mPDF + PhpSpreadsheet
- เปิดผ่าน Apache: http://localhost/libwork_new/public (kiosk: `/kiosk`, admin `wongnarin.s@msu.ac.th` / `w123`) หรือ `php artisan serve` + `npm run dev`
- `npm run build` ทุกครั้งหลังแก้หน้าเว็บ · `php artisan test` (sqlite in-memory; `APP_URL` ใน phpunit.xml ต้องเป็น http://localhost)
- ฐานใหม่: `php artisan migrate:fresh --seed` → `php artisan libwork:import-legacy` (รันซ้ำได้ อัปเดตตาม `legacy_id`, ไม่ทับชื่อกลุ่มงานที่แก้แล้ว และไม่ล้างกลุ่มของคนที่ระบบเดิมไม่มีกลุ่ม) → `php artisan libwork:draft-fiscal-year`
- cron บนเซิร์ฟเวอร์: `php artisan schedule:run` ทุกนาที (ร่างยอดวันลาทุก 1 ต.ค.)

## โครงสร้าง
- หน้า: `resources/js/Pages/*` · layout กำหนดใน `app.js`: `Home` → `PublicLayout`, `Kiosk/*` → ไม่มี layout, ที่เหลือ → `AppLayout` (sidebar)
- เมนูตาม role: `config/menu.php` จัดเป็นโมดูล (หัวข้อใน sidebar): staff/admin = "หน้าหลัก" (รายวัน … สรุปภาพรวม, สถิติ, … สะสมวันลา), admin = "ระบบ" (สมาชิก, ตั้งค่า) · `admin_only` ใช้ได้ทั้งโมดูลและเมนู · **สมาชิกเป็น admin เท่านั้น** (route `/staff/members` ใช้ `role:admin`) · สิทธิ์ route: middleware `role:admin,staff` ใน `routes/web.php` · หน้าแรกหลัง login: staff/admin → `/staff`, member → `/me`
- Sub-path: `<meta name="base-path">` + `resources/js/utils/url.js`; `app.js` เติม prefix ให้ Inertia request และ `fetch()` · ใช้ path ขึ้นต้น `/` ตามปกติ แต่ `<a href>` ธรรมดาและ `<img src>` ต้องครอบ `url()`
- ตรรกะหลักอยู่ใน `app/Support/`: `WorkCalculator` (กฎนับชั่วโมง), `ScheduleResolver` (รูปแบบเวลาของวัน, `isWorkday`), `AttendanceService` (punch / manualSave), `DailyReport`, `PersonReport`, `SummaryReport` (สรุปภาพรวม: วันทำการ/ไม่ลงเวลานับถึงวันนี้ตามช่วงทำงานของแต่ละคน, ลานับรวมล่วงหน้า, ไปราชการไม่รวมในยอดลา), `LeaveService`, `CalendarEvents`, `FiscalYear`, `MonthClose`, `Pdf`, `Xlsx`, `PhotoStore` · helper `thai_date()` / `thai_month()` ใน `app/helpers.php` · ฝั่ง JS `utils/thaiDate.js`
- ค่าตั้งค่า: `Setting::get()` / `put()` (cache) ค่าเริ่มต้นใน `Setting::DEFAULTS`

### ลงเวลา
- `schedules` (normal/ot × weekday/holiday/special) · `special_days` (วันที่ใช้รูปแบบพิเศษ) · `attendances` 1 แถว/คน/วัน/ประเภท (unique) · `punches` หลักฐานดิบ (`client_uuid` กันซ้ำตอนส่งคิวออฟไลน์) · `attendance_logs` ประวัติ HR แก้ (บังคับเหตุผล)
- Kiosk: `/kiosk` + `/kiosk/api/*` ยืนยันด้วย header `X-Kiosk-Token` (middleware `kiosk`, ยกเว้น CSRF) · รหัสลงทะเบียนใช้ครั้งเดียว 24 ชม. · คิวออฟไลน์ใน localStorage (`Pages/Kiosk/useKiosk.js`) รับย้อนหลัง ≤ 72 ชม. · ตรวจ authen เน็ตด้วย gstatic generate_204
- รูป private `storage/app/private/attendance/Y/m/d` ย่อ ≤ 480px (`PhotoStore`) เปิดผ่าน `/photos/attendance/{id}/{in|out}` เฉพาะ staff หรือเจ้าของ
- กดเข้าซ้ำ = ปฏิเสธ · กดออกหลายครั้ง = ใช้ครั้งล่าสุด · วันหยุดกดเวลาปกติไม่ได้ · OT ลงได้ทุกคน (28 ธ.ค. 2569 ผู้ใช้ให้ตัดสิทธิ์ OT รายคนออก เพราะแยกเครื่องแล้ว · คอลัมน์ `users.ot_eligible` ยังอยู่ในฐานแต่ไม่ใช้)

### วันลา
- `holidays` (`Holiday::map()` cache) · `leave_types` (category leave|duty, counts_quota, carry_over) · `leave_policies` (ตามประเภทบุคลากร) · `leave_records` (soft delete) · `leave_balances` (draft|confirmed, `system_carried_over` เทียบค่าที่ HR แก้) · `leave_adjustments` (member เห็น) · `leave_inquiries`
- แนบเอกสารใบลาได้ 2 แบบ (ไม่บังคับทั้งคู่): ไฟล์ (`attachment`, PDF/JPG/PNG ≤ 5 MB, private) และ/หรือลิงก์ (`attachment_url`, เพิ่ม 22 ธ.ค. 2569, รับเฉพาะ http/https ≤ 500 ตัว) · แสดงในประวัติวันลาและหน้า member · คู่มือเตือนให้แชร์ Drive เฉพาะคนในมหาวิทยาลัย
- `LeaveService::draftYear()` ยกยอดเฉพาะเมื่อปีก่อนมี `leave_balances` จริง และไม่ทับค่าที่ HR แก้/ยืนยันแล้ว · ลาคร่อมปีงบต้องแยกรายการ · ลาเกินสิทธิ์ต้องติ๊กยืนยัน · ลาซ้อนวันไม่ได้

### รายงานและปิดงวด
- PDF: `Pdf::make()` + `resources/views/pdf/*` · รายงานประจำวันมีโลโก้ `img/logos/library-dark.png` (ส่วนขาวเปลี่ยนเป็นน้ำเงิน ให้เห็นบนกระดาษ) · **ฟอนต์ garuda** (มากับ mPDF) — Sarabun ใช้ไม่ได้: เปิด OTL มีกล่อง □ หลังจุด (mPDF แทรก U+200B), ปิด OTL วรรณยุกต์หาย · `shrink_tables_to_fit => 0` + ตารางแยกต่อกลุ่มงาน `page-break-inside: avoid` · แคชฟอนต์ `storage/app/mpdf`
- Excel: `Xlsx::download()` (ฟอนต์ Tahoma, เวลาเป็นข้อความ)
- ปิดงวด: `MonthClose::anomalies()` blocking = no_out/no_in/absent/clash/offline (แก้ข้อมูลแล้วหายเอง หรือ HR "รับทราบ" → `anomaly_acks`), เพื่อทราบ = late/early · ปิดได้หลังสิ้นเดือน · ปิดแล้ว `MonthClose::assertOpen()` ล็อกแก้เวลา/วันลา และ kiosk ปฏิเสธคิวออฟไลน์ของงวดนั้น · admin ปลดล็อก (`month_closure_logs`)

## กับดักที่เจอแล้ว
- ค้นหา `attendances` ด้วย `whereDate('work_date', …)` เสมอ (sqlite เก็บ date เป็น datetime → `firstOrNew` แบบสตริงสร้างแถวซ้ำ)
- Faker th_TH: ห้าม `safeEmail()`/`userName()` (ต้องมี intl)
- ข้อมูลเดิม: `members.work_day` บางแถวเป็นปี พ.ศ. หรือ `0000-00-00`, `members.type` = official/staff/employee/parttime/maid
- Tailwind v4: `@utility` แทน `@layer components` ถ้าจะ `@apply` ต่อกัน
- หน้าที่มีไฟล์แนบใช้ `POST` (ไม่ใช่ PUT) + `forceFormData`
- กล้องและ GPS ในเบราว์เซอร์ต้อง HTTPS หรือ localhost

## เพิ่มหน้าใหม่
ใช้ skill `libwork-page` (`.claude/skills/libwork-page/SKILL.md`)
