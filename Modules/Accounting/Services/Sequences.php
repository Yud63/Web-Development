<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Accounting\Enums\DocumentType;

/** Cấp số chứng từ theo đơn vị, năm và loại. Quyền phải được kiểm tra trước khi gọi. */
final class Sequences
{
    /** Phải gọi trong DB::transaction() của nghiệp vụ: nghiệp vụ hủy thì số cũng được trả lại. */
    public function next(int $unitId, int $fiscalYear, DocumentType $type): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Cấp số phải nằm trong transaction.');
        }
        $key = ['unit_id' => $unitId, 'fiscal_year' => $fiscalYear, 'doc_type' => $type->value];

        // Một câu lệnh vừa tạo vừa tăng. Dòng bị khóa tới khi transaction xong, người sau phải chờ.
        DB::table('acc_sequences')->upsert(
            [$key + ['next_no' => 2]],
            array_keys($key),
            ['next_no' => DB::raw('acc_sequences.next_no + 1')],
        );

        return (int) DB::table('acc_sequences')->where($key)->value('next_no') - 1;
    }
}
