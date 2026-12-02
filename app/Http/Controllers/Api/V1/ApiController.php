<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

abstract class ApiController extends Controller
{
    public const DEFAULT_PER_PAGE = 50;

    public const MAX_PER_PAGE = 200;

    /**
     * Validation rules shared by every paginated list endpoint.
     *
     * @param  list<string>  $sortable
     * @return array<string, mixed>
     */
    protected function listRules(array $sortable = []): array
    {
        $rules = [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];

        if ($sortable !== []) {
            $rules['sort'] = ['nullable', Rule::in($sortable)];
            $rules['direction'] = ['nullable', Rule::in(['asc', 'desc'])];
        }

        return $rules;
    }

    protected function perPage(Request $request): int
    {
        return $request->integer('per_page', self::DEFAULT_PER_PAGE);
    }

    /**
     * Apply a whitelisted ?sort=&direction= pair, falling back to the given default column.
     *
     * @param  array<string, string>  $columns  public sort key => qualified column
     */
    protected function applySort(Builder $query, Request $request, array $columns, string $default, string $defaultDirection = 'desc'): void
    {
        $sort = (string) $request->input('sort', $default);
        $direction = (string) $request->input('direction', $defaultDirection);

        $query->orderBy($columns[$sort] ?? $columns[$default], $direction === 'asc' ? 'asc' : 'desc');

        $primaryKey = $query->getModel()->getQualifiedKeyName();
        if (($columns[$sort] ?? null) !== $primaryKey) {
            $query->orderBy($primaryKey, 'desc');
        }
    }

    /**
     * Read a filter that may be sent as `key=a,b` or `key[]=a&key[]=b`.
     *
     * @return list<string>
     */
    protected function listInput(Request $request, string $key): array
    {
        $value = $request->input($key);

        if ($value === null || $value === '') {
            return [];
        }

        $values = is_array($value) ? $value : explode(',', (string) $value);

        return collect($values)
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn (string $item) => $item !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Rules for a filter accepted as either a comma-separated string or an array.
     *
     * @return array<string, mixed>
     */
    protected function listFilterRules(string $key): array
    {
        return [
            $key => ['nullable'],
            $key.'.*' => ['string', 'max:255'],
        ];
    }
}
