<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\PostgresGrammar;

/** like في MySQL وSQLite لا تفرّق بين الحروف الكبيرة والصغيرة؛ نفس السلوك هنا لكل شاشات البحث. */
class CaseInsensitivePostgresGrammar extends PostgresGrammar
{
    protected function whereBasic(Builder $query, $where)
    {
        $where['operator'] = match (strtolower($where['operator'])) {
            'like' => 'ilike',
            'not like' => 'not ilike',
            default => $where['operator'],
        };

        return parent::whereBasic($query, $where);
    }
}
