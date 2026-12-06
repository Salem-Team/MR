<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * عندما يتعارض اسم علاقة HasMany مع عمود JSON/مصفوفة بنفس الاسم (مثل `documents` على CustodyExpense)،
 * قد يكون `getRelation()` قيمته `null` بعد eager load فيُكسر `foreach` أو تسلسل Inertia.
 * استخدم هذه الدالة بعد `load()` على النموذج أو العناصر الفرعية قبل أي تكرار أو إرسال للواجهة.
 */
final class EloquentRelationGuard
{
    public static function ensureLoadedRelationIsCollection(Model $model, string $relation): void
    {
        if (! $model->relationLoaded($relation)) {
            return;
        }
        if ($model->getRelation($relation) !== null) {
            return;
        }
        $model->setRelation($relation, collect());
    }
}
