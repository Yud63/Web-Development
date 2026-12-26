<?php

namespace Modules\Accounting\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Period;
use Modules\Accounting\Models\Unit;

/** Kỳ kế toán của từng đơn vị. Ngày là chuỗi YYYY-MM-DD. Quyền phải được kiểm tra trước khi gọi. */
final class Periods
{
    public function create(int $unitId, int $year, int $no, string $start, string $end): Period
    {
        [$start, $end] = [$this->date($start), $this->date($end)];
        if ($start > $end) {
            throw new InvalidArgumentException('Ngày đầu kỳ phải trước hoặc bằng ngày cuối kỳ.');
        }

        return DB::transaction(function () use ($unitId, $year, $no, $start, $end): Period {
            // Khóa đơn vị để hai người tạo kỳ cùng lúc không lọt qua bước kiểm tra chồng ngày.
            Unit::query()->lockForUpdate()->findOrFail($unitId);
            $overlap = Period::query()->where('unit_id', $unitId)
                ->where('start_date', '<=', $end)->where('end_date', '>=', $start)->first();
            if ($overlap) {
                throw new AccountingException('period_overlap', "Trùng ngày với kỳ {$overlap->period_no}/{$overlap->fiscal_year}.");
            }

            return Period::create(['unit_id' => $unitId, 'fiscal_year' => $year, 'period_no' => $no,
                'start_date' => $start, 'end_date' => $end]);
        });
    }

    /** Tạo 12 kỳ theo tháng dương lịch, bỏ qua kỳ đã có. */
    public function createYear(int $unitId, int $year): void
    {
        DB::transaction(function () use ($unitId, $year): void {
            $existing = Period::query()->where('unit_id', $unitId)->where('fiscal_year', $year)->pluck('period_no')->all();
            foreach (array_diff(range(1, 12), $existing) as $month) {
                $first = CarbonImmutable::createStrict($year, $month, 1);
                $this->create($unitId, $year, $month, $first->toDateString(), $first->endOfMonth()->toDateString());
            }
        });
    }

    /** Kỳ chứa ngày chứng từ, hoặc lỗi period_not_found. */
    public function forDate(int $unitId, string $date): Period
    {
        return $this->find($unitId, $date, lock: false);
    }

    /** Gọi trong transaction ghi sổ: khóa dòng kỳ rồi mới đọc trạng thái, để không lọt vào kỳ vừa khóa. */
    public function forPosting(int $unitId, string $date): Period
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Phải gọi trong transaction ghi sổ.');
        }
        $period = $this->find($unitId, $date, lock: true);
        if (! $period->status->acceptsPosting()) {
            throw new AccountingException('period_closed', "Kỳ {$period->period_no}/{$period->fiscal_year} đã khóa.");
        }

        return $period;
    }

    private function find(int $unitId, string $date, bool $lock): Period
    {
        $date = $this->date($date);

        return Period::query()->where('unit_id', $unitId)
            ->where('start_date', '<=', $date)->where('end_date', '>=', $date)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first() ?? throw new AccountingException('period_not_found', "Chưa có kỳ kế toán cho ngày $date.");
    }

    private function date(string $date): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new InvalidArgumentException("Ngày không hợp lệ: $date. Cần dạng YYYY-MM-DD.");
        }

        return $date;
    }
}
