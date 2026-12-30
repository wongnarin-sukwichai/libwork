<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    public const ROLES = ['admin', 'staff', 'member'];

    public const ROLE_LABELS = [
        'admin' => 'ผู้ดูแลระบบ',
        'staff' => 'เจ้าหน้าที่ (HR)',
        'member' => 'บุคลากร',
    ];

    protected $fillable = [
        'employee_code', 'prefix', 'first_name', 'last_name', 'email', 'password',
        'role', 'employment_type_id', 'department_id', 'position', 'start_date', 'end_date',
        'mobile_checkin', 'flex_time', 'is_active', 'last_login_at', 'legacy_id',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $appends = ['full_name'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'start_date' => 'date',
            'end_date' => 'date',
            'flex_time' => 'boolean',
            'mobile_checkin' => 'boolean',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // ย้ายกลุ่มงาน: ลำดับเดิมใช้กับกลุ่มใหม่ไม่ได้ ให้ไปต่อท้ายกลุ่มใหม่ก่อน
        static::updating(function (User $user) {
            if ($user->isDirty('department_id')) {
                $user->sort_order = null;
            }
        });
    }

    /** ลำดับในกลุ่มงาน: ที่ admin จัดไว้ก่อน · ยังไม่จัด = ตามประเภทบุคลากรแล้วตามชื่อ (ใช้ชุดเดียวกันทุกหน้า) */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderByRaw('users.sort_order is null')
            ->orderBy('users.sort_order')
            ->orderByRaw('coalesce((select t.sort_order from employment_types t where t.id = users.employment_type_id), 99999)')
            ->orderBy('users.first_name')
            ->orderBy('users.id');
    }

    /** ใช้งานอยู่วันนี้: ไม่ถูกระงับและยังไม่เลยวันสิ้นสุด (เงื่อนไขเดียวกับ SignOutInactive) */
    public function scopeCurrent(Builder $query, bool $current = true): Builder
    {
        $today = now()->toDateString();

        return $current
            ? $query->where('is_active', true)->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today))
            : $query->where(fn ($q) => $q->where('is_active', false)->orWhereDate('end_date', '<', $today));
    }

    /** คนที่ต้องอยู่ในรายงานแม้ไม่มีการลงเวลา: ใช้งานอยู่ หรือมีวันสิ้นสุด (ระงับแล้วยังแสดงถึงวันนั้น · ผู้เรียกกรองช่วงวันเอง) */
    public function scopeReportable(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('is_active', true)->orWhereNotNull('end_date'));
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => trim(($this->prefix ?? '').$this->first_name.' '.$this->last_name));
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function employmentType(): BelongsTo
    {
        return $this->belongsTo(EmploymentType::class);
    }

    public function departmentAssignments(): HasMany
    {
        return $this->hasMany(DepartmentAssignment::class)->orderByDesc('effective_from')->orderByDesc('id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** ใบลาทั้งหมด รวมที่ลบไปแล้ว (ใช้นับ/ล้างตอนลบบุคลากร) */
    public function allLeaveRecords(): HasMany
    {
        return $this->hasMany(LeaveRecord::class)->withTrashed();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** staff และ admin ใช้เมนูฝั่งเจ้าหน้าที่ */
    public function isStaff(): bool
    {
        return in_array($this->role, ['admin', 'staff'], true);
    }

    /** หน้าแรกหลัง login ตาม role */
    public function homePath(): string
    {
        return $this->isStaff() ? '/staff' : '/me';
    }

    /** กลุ่มงาน ณ วันที่กำหนด (ใช้จัดกลุ่มรายงานย้อนหลัง) */
    public function departmentIdOn(CarbonInterface|string $date): ?int
    {
        $date = is_string($date) ? $date : $date->toDateString();

        return $this->departmentAssignments()
            ->whereDate('effective_from', '<=', $date)
            ->value('department_id') ?? $this->department_id;
    }

    /**
     * ย้ายกลุ่มงานโดยมีวันที่มีผล และอัปเดตกลุ่มงานปัจจุบันถ้าวันที่มีผลมาถึงแล้ว
     */
    public function moveToDepartment(int $departmentId, string $effectiveFrom, ?int $byUserId = null, ?string $note = null): void
    {
        $this->departmentAssignments()->create([
            'department_id' => $departmentId,
            'effective_from' => $effectiveFrom,
            'created_by' => $byUserId,
            'note' => $note,
        ]);

        $current = $this->departmentIdOn(now());
        if ($current !== $this->department_id) {
            $this->forceFill(['department_id' => $current])->save();
        }
    }
}
