<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

class ResponseFilters
{
    public static function dates(Builder $query, array $filters, string $column): Builder
    {
        if (isset($filters['from'])) {
            $query->where($column, '>=', PollTime::local($filters['from']));
        }
        if (isset($filters['to'])) {
            $query->where($column, '<', PollTime::local($filters['to'])->addDay());
        }

        return $query;
    }

    public static function apply(Builder $query, array $filters): Builder
    {
        if (isset($filters['link_id'])) {
            $query->where('short_link_id', $filters['link_id']);
        }
        if (! empty($filters['suspicious'])) {
            $query->where('suspicious', true);
        }

        return self::dates($query, $filters, 'submitted_at');
    }
}
