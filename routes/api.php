<?php

use App\Http\Controllers\StatsController;
use Illuminate\Support\Facades\Route;

// API สถิติให้ระบบอื่น (เช่น LibBoard) · ยอดรวมเท่านั้น · Authorization: Bearer <token จาก ตั้งค่า › API token>
Route::get('/stats/summary', [StatsController::class, 'api'])->middleware('throttle:60,1');
