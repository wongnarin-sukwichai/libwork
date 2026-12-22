<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * คู่มือการใช้งาน 2 เล่ม · เนื้อหาเป็น Markdown ใน resources/docs/ แก้ไฟล์แล้วเห็นทันที ไม่ต้อง build
 * - staff-manual.md = คู่มือ staff (HR) เห็นทั้ง staff และ admin
 * - admin-manual.md = คู่มือ admin เห็นเฉพาะ admin
 *
 * รูปแบบเพิ่มเติมจาก Markdown ปกติ (บล็อกซ้อนกันไม่ได้):
 * - ข้อความก่อน ## แรก = หน้าแรกของคู่มือ · แต่ละ ## = 1 หัวข้อ แสดงทีละหัวข้อ
 * - :::tasks  แต่ละบรรทัด "- ไอคอน | ชื่องาน | sec-2 | คำอธิบาย" → การ์ดงานที่ใช้บ่อย (ไอคอนต้องมีใน Components/Icon.vue)
 * - :::tip / :::warn  ... :::  → กล่องเคล็ดลับ / ข้อควรระวัง
 * - :::more หัวข้อ ... :::     → ส่วน "อ่านเพิ่มเติม" กดเปิด-ปิด
 * - รูป ![คำบรรยาย](img/manual/x.png) อยู่บรรทัดเดียว → กรอบรูป + คำบรรยายใต้รูป (ภาพจาก scripts/manual-shots.mjs)
 */
class ManualController extends Controller
{
    public const BOOKS = [
        'staff' => ['title' => 'คู่มือ staff (HR)', 'file' => 'staff-manual.md'],
        'admin' => ['title' => 'คู่มือ admin', 'file' => 'admin-manual.md'],
    ];

    public function show(Request $request): Response
    {
        $isAdmin = $request->user()->isAdmin();
        $book = $request->query('book', 'staff');
        if (! isset(self::BOOKS[$book])) {
            $book = 'staff';
        }
        abort_if($book === 'admin' && ! $isAdmin, 403);

        $path = resource_path('docs/'.self::BOOKS[$book]['file']);
        $markdown = is_file($path) ? str_replace("\r\n", "\n", file_get_contents($path)) : '';

        // แยกการ์ดงานออกมาเป็นข้อมูล (หน้าเว็บวาดการ์ดพร้อมไอคอนเอง)
        $tasks = [];
        $markdown = preg_replace_callback('/^:::tasks\n(.*?)\n:::$/msu', function ($m) use (&$tasks) {
            foreach (explode("\n", $m[1]) as $line) {
                $parts = array_map('trim', explode('|', ltrim(trim($line), '- ')));
                if (count($parts) >= 3) {
                    $tasks[] = ['icon' => $parts[0], 'title' => $parts[1], 'target' => $parts[2], 'desc' => $parts[3] ?? ''];
                }
            }

            return '';
        }, $markdown);

        // แบ่งหน้าแรก (ก่อน ## แรก) กับหัวข้อ ##
        $chunks = preg_split('/^## +/mu', $markdown);
        $intro = $this->render(array_shift($chunks));
        $sections = [];
        foreach ($chunks as $i => $chunk) {
            [$title, $body] = array_pad(explode("\n", $chunk, 2), 2, '');
            $sections[] = ['id' => 'sec-'.($i + 1), 'title' => trim($title), 'html' => $this->render($body)];
        }

        $books = collect(self::BOOKS)->only($isAdmin ? ['staff', 'admin'] : ['staff'])
            ->map(fn ($b, $key) => ['key' => $key, 'title' => $b['title']])->values();

        return Inertia::render('Admin/Manual', [
            'book' => $book,
            'books' => $books,
            'intro' => $intro,
            'tasks' => $tasks,
            'sections' => $sections,
            'updatedAt' => is_file($path) ? date('Y-m-d', filemtime($path)) : null,
        ]);
    }

    /** Markdown → HTML พร้อมบล็อก :::tip / :::warn / :::more */
    private function render(string $markdown): string
    {
        $blocks = [];
        $markdown = preg_replace_callback('/^:::(tip|warn|more)(?: +([^\n]+))?\n(.*?)\n:::$/msu', function ($m) use (&$blocks) {
            $inner = $this->markdown($m[3]);
            $blocks[] = match ($m[1]) {
                'tip' => '<div class="callout callout-tip"><div class="callout-head">💡 เคล็ดลับ</div>'.$inner.'</div>',
                'warn' => '<div class="callout callout-warn"><div class="callout-head">⚠️ ข้อควรระวัง</div>'.$inner.'</div>',
                'more' => '<details class="more"><summary>'.e($m[2] ?: 'อ่านเพิ่มเติม').'</summary><div class="more-body">'.$inner.'</div></details>',
            };

            return "\n@@BLOCK".(count($blocks) - 1)."@@\n";
        }, $markdown);

        $html = $this->markdown($markdown);

        return preg_replace_callback('/<p>@@BLOCK(\d+)@@<\/p>/u', fn ($m) => $blocks[(int) $m[1]], $html);
    }

    private function markdown(string $markdown): string
    {
        // ไฟล์เขียนโดยทีมเราเอง แต่ยังกัน HTML ดิบไว้ (escape) และไม่ให้ลิงก์ javascript:
        $html = Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]);

        // รูปที่อ้างแบบ path สัมพัทธ์ (img/manual/...) ให้ชี้ตาม base path ของระบบ
        $html = preg_replace('/<img src="(?!https?:|\/)([^"]+)"/u', '<img src="'.url('/').'/$1" loading="lazy"', $html);

        // รูปที่อยู่บรรทัดเดียว → กรอบรูป + คำบรรยาย (จาก alt) · กดรูปเพื่อเปิดขนาดเต็ม
        return preg_replace_callback('/<p>(<img src="([^"]+)"[^>]*alt="([^"]*)"[^>]*>)<\/p>/u', function ($m) {
            $img = str_replace('<img ', '<img'.$this->displayWidth($m[2]).' ', $m[1]);

            return '<figure class="shot"><a href="'.$m[2].'" target="_blank" rel="noopener" title="เปิดภาพขนาดเต็ม">'.$img.'</a>'
                .($m[3] !== '' ? '<figcaption>'.$m[3].'</figcaption>' : '').'</figure>';
        }, $html);
    }

    /** ภาพจาก scripts/manual-shots.mjs ถ่ายที่ความละเอียด 1.5 เท่า → แสดงเท่าขนาดจริงบนจอ ไม่ขยายภาพเล็กจนใหญ่เกิน */
    private function displayWidth(string $src): string
    {
        $file = public_path(ltrim(Str::after($src, url('/')), '/'));
        $size = is_file($file) ? @getimagesize($file) : false;

        return $size ? ' style="max-width: '.(int) round($size[0] / 1.5).'px"' : '';
    }
}
