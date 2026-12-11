<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;

class DocumentSearchFilters
{
    public static function apply(
        Builder $query,
        array $filters = []
    ): Builder {

        if (! empty($filters['date_from'])) {

            $query->where(
                'd.document_date',
                '>=',
                $filters['date_from']
            );
        }

        if (! empty($filters['date_to'])) {

            $query->where(
                'd.document_date',
                '<=',
                $filters['date_to']
            );
        }

        if (! empty($filters['author'])) {

            $query->whereRaw(
                'LOWER(d.author) = LOWER(?)',
                [trim($filters['author'])]
            );
        }

        if (! empty($filters['document_id'])) {

            $query->where(
                'd.id',
                $filters['document_id']
            );
        }

        return $query;
    }
}
