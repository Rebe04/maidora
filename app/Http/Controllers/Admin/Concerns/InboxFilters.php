<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Enums\HasLabel;
use App\Enums\UserRole;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

trait InboxFilters
{
    /** Rows per page in an inbox list. */
    protected const PER_PAGE = 20;

    /**
     * How many rows each status has, plus `all`, for the inbox's status tabs.
     *
     * @param  Builder<Model>  $query
     * @param  list<BackedEnum>  $statuses
     * @return array<string, int>
     */
    protected function counts(Builder $query, array $statuses): array
    {
        $counts = $query->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $byStatus = [];

        foreach ($statuses as $status) {
            $byStatus[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return ['all' => (int) $counts->sum(), ...$byStatus];
    }

    /**
     * @param  list<BackedEnum&HasLabel>  $statuses
     * @return list<array{value: string, label: string}>
     */
    protected function statuses(array $statuses): array
    {
        return array_map(fn (BackedEnum&HasLabel $status) => ['value' => (string) $status->value, 'label' => $status->label()], $statuses);
    }

    /**
     * The people a lead can be assigned to: everyone with admin access.
     *
     * @return Collection<int, array{id: int, name: string}>
     */
    protected function team(): Collection
    {
        return User::query()->whereIn('role', UserRole::staff())->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name]);
    }

    /**
     * Narrows a query to rows whose columns contain the search term (LIKE wildcards in it are literal).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    protected function search(Builder $query, string $term, array $columns): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        // An explicit ESCAPE character, so MySQL and SQLite (tests) treat it the same way.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
        $grammar = $query->getQuery()->getGrammar();

        return $query->where(function (Builder $query) use ($columns, $like, $grammar) {
            foreach ($columns as $column) {
                $query->orWhereRaw($grammar->wrap($column)." like ? escape '!'", [$like]);
            }
        });
    }

    /** A visitor-supplied URL, only when it is a web address (never `javascript:` and the like). */
    protected function webUrl(?string $url): ?string
    {
        return $url !== null && preg_match('#^https?://#i', $url) ? $url : null;
    }
}
