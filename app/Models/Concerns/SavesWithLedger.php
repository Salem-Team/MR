<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\DB;

/** الحفظ (أو الحذف) وقيده وحدة واحدة: لو فشل القيد يتراجع المستند معه. */
trait SavesWithLedger
{
    public function save(array $options = [])
    {
        return DB::transaction(fn () => parent::save($options));
    }

    public function delete()
    {
        return DB::transaction(fn () => parent::delete());
    }
}
