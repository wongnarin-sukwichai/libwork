<?php

namespace App\Http\Controllers;

use App\Support\ApiToken;
use App\Support\FiscalYear;
use App\Support\StatsReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** สถิติภาพรวม: หน้าเว็บ (staff/admin) และ API ให้ระบบอื่น (Bearer token) ใช้ข้อมูลชุดเดียวกัน */
class StatsController extends Controller
{
    public function page(Request $request): Response
    {
        $fy = $this->fiscalYear($request);

        return Inertia::render('Staff/Stats', [
            'stats' => StatsReport::cached($fy),
            'years' => range(FiscalYear::current(), FiscalYear::current() - 4),
        ]);
    }

    /** GET /api/stats/summary?fy=2570 · Authorization: Bearer <token> */
    public function api(Request $request): JsonResponse
    {
        if (! ApiToken::check($request->bearerToken())) {
            return response()->json(['message' => 'token ไม่ถูกต้อง'], 401);
        }

        return response()->json(StatsReport::cached($this->fiscalYear($request)), 200, [], JSON_UNESCAPED_UNICODE);
    }

    private function fiscalYear(Request $request): int
    {
        $fy = (int) $request->query('fy', FiscalYear::current());

        return $fy >= 2560 && $fy <= FiscalYear::current() ? $fy : FiscalYear::current();
    }
}
