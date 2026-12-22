<?php

namespace App\Support;

use App\Models\EmploymentType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * สถิติภาพรวม (ยอดรวมเท่านั้น ไม่มีชื่อ/รูป/ข้อมูลรายบุคคล) · ใช้ทั้งเมนู "สถิติ" และ API ให้ระบบอื่น (LibBoard)
 * ช่วงเวลา = ปีงบประมาณ (1 ต.ค. – 30 ก.ย.) นับถึงวันนี้ · ตัวเลขรายเดือนใช้กฎเดียวกับ SummaryReport
 */
class StatsReport
{
    public const CACHE_SECONDS = 300;

    /** ข้อมูลจากแคช (5 นาที) ให้ API ที่ถูกเรียกถี่ไม่คำนวณใหม่ทุกครั้ง */
    public static function cached(?int $fy = null): array
    {
        $fy ??= FiscalYear::current();

        return Cache::remember("stats.report.{$fy}", self::CACHE_SECONDS, fn () => self::build($fy));
    }

    public static function build(?int $fy = null): array
    {
        $fy ??= FiscalYear::current();
        $today = CarbonImmutable::today();
        $from = FiscalYear::start($fy);
        $to = FiscalYear::end($fy)->min($today);
        $summary = $from->lessThanOrEqualTo($to) ? SummaryReport::build($from, $to) : null;

        return [
            'generated_at' => now()->toIso8601String(),
            'fiscal_year' => $fy,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'headcount' => self::headcount($today),
            'today' => self::today($today),
            'totals' => $summary ? self::totals($summary) : null,
            'months' => $summary ? self::months($summary['months']) : [],
            'departments' => $summary ? self::departments($summary['groups']) : [],
        ];
    }

    /** จ. จำนวนบุคลากรที่ทำงานอยู่วันนี้ แยกตามประเภท */
    private static function headcount(CarbonImmutable $today): array
    {
        $users = User::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', $today))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today))
            ->get(['id', 'employment_type_id']);

        $byType = EmploymentType::query()->ordered()->get(['id', 'name'])
            ->map(fn ($t) => ['name' => $t->name, 'count' => $users->where('employment_type_id', $t->id)->count()])
            ->filter(fn ($r) => $r['count'] > 0)
            ->values()
            ->when($users->whereNull('employment_type_id')->count(), fn ($c, $n) => $c->push(['name' => 'ไม่ระบุประเภท', 'count' => $n]))
            ->all();

        return ['total' => $users->count(), 'by_type' => $byType];
    }

    /** ก. วันนี้ (เวลาปกติ) + จำนวนคนที่มีรายการ OT */
    private static function today(CarbonImmutable $today): array
    {
        $normal = DailyReport::build($today->toDateString());
        $s = $normal['stats'];
        $ot = DailyReport::build($today->toDateString(), 'ot')['stats']['total'];

        return [
            'date' => $today->toDateString(),
            'workday' => $normal['workday'],
            'total' => $s['total'],
            'present' => $s['present'],     // มีเวลาเข้า (รวมคนที่สาย)
            'late' => $s['late'],
            'leave' => $s['leave'],
            'duty' => $s['duty'],
            'not_checked_in' => max(0, $s['total'] - $s['present'] - $s['leave'] - $s['duty']),
            'ot' => $ot,
        ];
    }

    /** ยอดรวมทั้งปีงบถึงวันนี้ (หน่วย: วัน = คน-วัน, ครึ่งวัน = 0.5) */
    private static function totals(array $summary): array
    {
        $t = $summary['total'];

        return [
            'people' => $summary['people'],
            'workdays' => $summary['workdays'],   // วันทำการตามปฏิทินที่ผ่านมาแล้ว
            'present_days' => $t['present'],
            'absent_days' => $t['absent'],
            'late_count' => $t['late_count'],
            'late_minutes' => $t['late_minutes'],
            'leave_days' => [
                'sick' => $t['leave']['sick'],
                'personal' => $t['leave']['personal'],
                'vacation' => $t['leave']['vacation'],
                'other' => $t['leave']['other'],
            ],
            'leave_total' => $t['leave_total'],
            'duty_days' => $t['leave']['duty'],
            'ot_hours' => round($t['ot_minutes'] / 60, 1),
            'ot_special_hours' => round($t['ot_special_minutes'] / 60, 1),
        ];
    }

    /** ข. + ค. รายเดือน: วันลาแยกประเภท, ไปราชการ, สาย, OT */
    private static function months(array $months): array
    {
        return array_map(fn ($m) => [
            'month' => $m['month'],
            'label' => thai_month($m['month'].'-01'),
            'present_days' => $m['present'],
            'absent_days' => $m['absent'],
            'leave_days' => [
                'sick' => $m['by_type']['sick'],
                'personal' => $m['by_type']['personal'],
                'vacation' => $m['by_type']['vacation'],
                'other' => $m['by_type']['other'],
            ],
            'leave_total' => $m['leave'],
            'duty_days' => $m['duty'],
            'late_count' => $m['late_count'],
            'ot_hours' => round($m['ot_minutes'] / 60, 1),
        ], $months);
    }

    /** ง. แยกกลุ่มงาน: ยอดรวมและเฉลี่ยต่อคน (กลุ่มเล็ก/ใหญ่เทียบกันได้) */
    private static function departments(array $groups): array
    {
        return collect($groups)
            ->filter(fn ($g) => count($g['rows']) > 0)
            ->map(function ($g) {
                $n = count($g['rows']);
                $t = $g['total'];
                $avg = fn ($v) => round($v / $n, 2);

                return [
                    'name' => $g['name'],
                    'people' => $n,
                    'leave_days' => $t['leave_total'],
                    'duty_days' => $t['leave']['duty'],
                    'late_count' => $t['late_count'],
                    'absent_days' => $t['absent'],
                    'ot_hours' => round($t['ot_minutes'] / 60, 1),
                    'per_person' => [
                        'leave_days' => $avg($t['leave_total']),
                        'late_count' => $avg($t['late_count']),
                        'absent_days' => $avg($t['absent']),
                        'ot_hours' => $avg($t['ot_minutes'] / 60),
                    ],
                ];
            })
            ->values()
            ->all();
    }
}
