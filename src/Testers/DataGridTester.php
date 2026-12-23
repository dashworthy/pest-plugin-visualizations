<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginVisualizations\Testers;

use Closure;
use Dashworthy\PestPluginVisualizations\Concerns\AssertsVisualizationEndpoints;
use Dashworthy\PestPluginVisualizations\Concerns\ResolvesVisualizableFields;
use Dashworthy\Visualizations\Contracts\VisualizationContract;
use Dashworthy\Visualizations\Data\FilterSetData;
use Dashworthy\Visualizations\Data\SortData;
use Dashworthy\Visualizations\Data\VisualizationData;
use Dashworthy\Visualizations\DataGrids\Abstracts\Column;
use Dashworthy\Visualizations\DataGrids\Abstracts\DataGrid;
use Dashworthy\Visualizations\Enums\FilterOperator;
use Dashworthy\Visualizations\Enums\FilterSetOperator;
use Dashworthy\Visualizations\Enums\SortOperator;
use Dashworthy\Visualizations\Query\GenerateVisualizationQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;

final class DataGridTester
{
    use AssertsVisualizationEndpoints;
    use ResolvesVisualizableFields;

    private DataGrid $dataGrid;

    private VisualizationData $visualizationData;

    /**
     * Whether the current context sorts by the grid's own default sorts.
     */
    private bool $withDefaultSorts = false;

    /**
     * The page the row assertions see, or null for every row.
     *
     * @var array{page: int, per_page: int}|null
     */
    private ?array $page = null;

    /**
     * Whether the row assertions read the data endpoint rather than run the grid's query here.
     */
    private bool $throughDataEndpoint = false;

    public function __construct(string $class)
    {
        if (! class_exists($class)) {
            test()->fail("Class [{$class}] does not exist.");
        }

        if (! is_subclass_of($class, DataGrid::class)) {
            test()->fail("Class [{$class}] is not a DataGrid.");
        }

        $this->dataGrid = new $class;
        $this->visualizationData = new VisualizationData;
    }

    public function assertHasColumn(string $field): static
    {
        expect($this->findColumn($field))->toBeArray();

        return $this;
    }

    public function assertMissingColumn(string $field): static
    {
        $column = $this->findByField($this->dataGrid->getColumns(), $field);

        expect($column)->toBeNull("Column [{$field}] was found but should not exist in the DataGrid schema.");

        return $this;
    }

    public function assertColumnCount(int $count): static
    {
        expect($this->dataGrid->getColumns())->toHaveCount($count);

        return $this;
    }

    /**
     * The grid's columns are exactly these, in this order, as its schema sends them.
     *
     * A list names each column's field; a map names each field's header as well. Fields may be friendly ('Name') or
     * prefixed ('column_Name'). Compared as toBe() compares, so a column added, dropped, moved or renamed fails.
     *
     * @param  array<array-key, string>  $columns
     */
    public function assertColumns(array $columns): static
    {
        $declared = $this->dataGrid->getColumns();

        if (array_is_list($columns)) {
            expect($declared->map(fn (Column $column): string => $column->getField())->values()->all())
                ->toBe(array_map(fn (string $field): string => $this->resolveField($declared, $field), $columns));

            return $this;
        }

        $expected = [];

        foreach ($columns as $field => $header) {
            $expected[$this->resolveField($declared, (string) $field)] = $header;
        }

        expect($declared->mapWithKeys(fn (Column $column): array => [$column->getField() => $column->getHeader()])->all())
            ->toBe($expected);

        return $this;
    }

    /**
     * The column's meta holds these keys and values, as the schema endpoint sends them.
     *
     * The meta is serialised to JSON first, so a chip's Severity enums are compared as the values the page receives.
     * Compared key by key as toMatchArray() compares, so the meta may hold more.
     *
     * @param  array<string, mixed>  $meta
     */
    public function assertColumnMeta(string $field, array $meta): static
    {
        $sent = json_decode(json_encode($this->findColumn($field)['meta'], JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        expect($sent)->toMatchArray($meta);

        return $this;
    }

    /**
     * The grid's default sorts, which its schema sends and its page applies to the first data request, are exactly
     * these, in this order: each field with 'asc', 'desc' or a SortOperator.
     *
     * The expected fields may be friendly or prefixed. The grid's are compared as it declares them, because the data
     * endpoint matches a sort only against prefixed fields: a default sort declared as 'Name' sorts nothing, and fails.
     *
     * @param  array<string, SortOperator|string>  $sorts
     */
    public function assertDefaultSorts(array $sorts): static
    {
        $visualizables = $this->dataGrid->getVisualizables();
        $expected = [];

        foreach ($sorts as $field => $direction) {
            $expected[] = [$this->resolveField($visualizables, (string) $field) => $direction instanceof SortOperator ? $direction->value : $direction];
        }

        $declared = $this->dataGrid->getDefaultSorts()
            ->map(fn (SortData $sort): array => [$sort->field => $sort->sortOperator->value])
            ->values()
            ->all();

        expect($declared)->toBe($expected);

        return $this;
    }

    public function assertColumnIsSortable(string $field): static
    {
        expect($this->findColumn($field)['is_sortable'])->toBeTrue("Column [{$field}] is not sortable.");

        return $this;
    }

    public function assertColumnIsNotSortable(string $field): static
    {
        expect($this->findColumn($field)['is_sortable'])->toBeFalse("Column [{$field}] is sortable but should not be.");

        return $this;
    }

    public function assertColumnIsFilterable(string $field): static
    {
        expect($this->findColumn($field)['is_filterable'])->toBeTrue("Column [{$field}] is not filterable.");

        return $this;
    }

    public function assertColumnIsNotFilterable(string $field): static
    {
        expect($this->findColumn($field)['is_filterable'])->toBeFalse("Column [{$field}] is filterable but should not be.");

        return $this;
    }

    public function assertColumnIsHidden(string $field): static
    {
        expect($this->findColumn($field)['is_hidden'])->toBeTrue("Column [{$field}] is not hidden.");

        return $this;
    }

    public function assertColumnIsVisible(string $field): static
    {
        expect($this->findColumn($field)['is_hidden'])->toBeFalse("Column [{$field}] is hidden.");

        return $this;
    }

    public function assertColumnIsRowKey(string $field): static
    {
        expect($this->findColumn($field)['is_row_key'])->toBeTrue("Column [{$field}] is not a row key.");

        return $this;
    }

    public function assertColumnIsHydrated(string $field): static
    {
        $column = $this->findByField($this->dataGrid->getColumns(), $field);

        if ($column === null) {
            test()->fail("Column [{$field}] was not found in the DataGrid schema.");
        }

        expect($column->hasExpression())->toBeFalse("Column [{$field}] is not hydrated.");

        return $this;
    }

    public function assertHasFloatingFilter(string $field): static
    {
        $filter = $this->findByField($this->dataGrid->getFloatingFilters(), $field);

        if ($filter === null) {
            test()->fail("Floating filter [{$field}] was not found in the DataGrid schema.");
        }

        expect($filter)->not->toBeNull();

        return $this;
    }

    public function assertMissingFloatingFilter(string $field): static
    {
        $filter = $this->findByField($this->dataGrid->getFloatingFilters(), $field);

        expect($filter)->toBeNull("Floating filter [{$field}] was found but should not exist.");

        return $this;
    }

    public function usingFilterSets(Closure $configure): static
    {
        $this->startContext();
        $configure($this->visualizationData);

        return $this;
    }

    public function usingSorts(Closure $configure): static
    {
        $this->startContext();
        $configure($this->visualizationData);

        return $this;
    }

    /**
     * Sort the rows by the grid's own default sorts, as its page sends them with its first data request.
     *
     * They are sent as the grid declares them, not resolved from friendly names as usingSorts() is: the data endpoint
     * ignores a sort on an unprefixed field, so the row assertions must too. They replace the current context's sorts
     * and keep its filter sets, so call this after usingFilterSets().
     */
    public function usingDefaultSorts(): static
    {
        $this->withDefaultSorts = true;

        return $this;
    }

    /**
     * Only the rows of one page, as the data endpoint pages them, so a sort that does not order every row is seen as
     * rows repeated or skipped across pages. Kept until changed, or until usingFilterSets() or usingSorts() starts a
     * new context.
     */
    public function usingPage(int $page, int $perPage): static
    {
        $this->page = ['page' => $page, 'per_page' => $perPage];

        return $this;
    }

    /**
     * Read the rows from the grid's data endpoint instead of running its query here.
     *
     * The query alone cannot see what a request to the grid's route carries: the parameters the route binds, its
     * middleware and the signed-in user. A grid scoped to its route's parent, such as projects/{project}, can only run
     * there. Each row assertion then posts the current filter sets, sorts and page, with actingAs(), withSession() and
     * withRouteParameters(), fails unless the endpoint answers 200, and sees the rows the page does, as JSON decodes
     * them. Without usingPage() the endpoint's own page size applies.
     */
    public function usingDataEndpoint(): static
    {
        $this->throughDataEndpoint = true;

        return $this;
    }

    public function assertRowCount(int $expected): static
    {
        expect($this->rowCount())->toBe($expected);

        return $this;
    }

    public function assertNoResults(): static
    {
        expect($this->rowCount())->toBe(0);

        return $this;
    }

    /**
     * The values of one column across the rows, in row order, are exactly these.
     *
     * Compared as toBe() compares, so a null is not '' and a 0 is not a null, where assertRowMatches() compares
     * loosely. A value stands for each row, so the list states the row count too.
     *
     * @param  list<mixed>  $values
     */
    public function assertColumnValues(string $field, array $values): static
    {
        $column = $this->findByField($this->dataGrid->getColumns(), $field);

        if (! $column instanceof Column) {
            Assert::fail("Column [{$field}] was not found in the DataGrid schema.");
        }

        $key = $column->getField();

        $actual = $this->rows()
            ->map(fn (array $row): mixed => array_key_exists($key, $row) ? $row[$key] : Assert::fail("Column [{$field}] is not in the rows."))
            ->all();

        expect($actual)->toBe($values, "The values of column [{$field}], in row order, differ.");

        return $this;
    }

    /**
     * Every filter the grid takes answers: for each column and floating filter, and each FilterOperator, the data
     * endpoint is posted that one filter and must answer 200.
     *
     * The page offers a filter by its field and operator alone, so a column whose SQL breaks under one operator, or an
     * operator the application cannot handle, is found here rather than by a user. in and notIn are sent $listValue,
     * by default a null and $value, because a null in the list matches the rows with no value and has its own SQL.
     *
     * @param  list<mixed>|null  $listValue
     */
    public function assertFiltersServed(mixed $value = '1', ?array $listValue = null): static
    {
        $listValue ??= [null, $value];

        foreach ($this->dataGrid->getVisualizables() as $visualizable) {
            foreach (FilterOperator::cases() as $operator) {
                $response = $this->postToEndpoint($this->dataRouteName(), [
                    'filter_sets' => [[
                        'filter_set_operator' => FilterSetOperator::AND->value,
                        'filters' => [[
                            'field' => $visualizable->getField(),
                            'filter_operator' => $operator->value,
                            'value' => in_array($operator, [FilterOperator::IN, FilterOperator::NOT_IN], true) ? $listValue : $value,
                        ]],
                    ]],
                ]);

                try {
                    $response->assertOk();
                } catch (AssertionFailedError $failure) {
                    Assert::fail("Filtering [{$visualizable->getField()}] with [{$operator->value}]: {$failure->getMessage()}");
                }
            }
        }

        return $this;
    }

    public function assertRowMatches(array $expected): static
    {
        $results = $this->rows();
        $expected = $this->resolveExpectedRow($expected, $this->dataGrid->getVisualizables());
        $filtered = $results;

        foreach ($expected as $key => $value) {
            $filtered = $filtered->filter(
                fn ($row) => array_key_exists($key, $row) && $row[$key] == $value
            );
        }

        if ($filtered->isEmpty()) {
            test()->fail(
                'No row matching '.json_encode($expected)." was found.\nResults:\n".
                json_encode($results->values()->toArray(), JSON_PRETTY_PRINT)
            );
        }

        expect($filtered->isNotEmpty())->toBeTrue();

        return $this;
    }

    public function assertRowMissing(array $expected): static
    {
        $results = $this->rows();
        $expected = $this->resolveExpectedRow($expected, $this->dataGrid->getVisualizables());
        $filtered = $results;

        foreach ($expected as $key => $value) {
            $filtered = $filtered->filter(
                fn ($row) => array_key_exists($key, $row) && $row[$key] == $value
            );
        }

        if ($filtered->isNotEmpty()) {
            test()->fail(
                'A row matching '.json_encode($expected)." was found but should not exist.\nResults:\n".
                json_encode($results->values()->toArray(), JSON_PRETTY_PRINT)
            );
        }

        expect($filtered->isEmpty())->toBeTrue();

        return $this;
    }

    /**
     * A new context: no filter sets, no sorts, every row.
     */
    private function startContext(): void
    {
        $this->visualizationData = new VisualizationData;
        $this->withDefaultSorts = false;
        $this->page = null;
    }

    /**
     * The current context's filter sets and sorts, their friendly fields resolved to the prefixed ones the query
     * matches, with the grid's default sorts, as declared, in place of the sorts when usingDefaultSorts() asked.
     */
    private function contextData(): VisualizationData
    {
        $this->resolveVisualizationData($this->visualizationData, $this->dataGrid->getVisualizables());

        if (! $this->withDefaultSorts) {
            return $this->visualizationData;
        }

        $data = clone $this->visualizationData;
        $data->sorts = $this->dataGrid->getDefaultSorts();

        return $data;
    }

    private function buildQuery(): Builder
    {
        $query = GenerateVisualizationQuery::make()->handle(
            $this->dataGrid->getQuery(),
            $this->dataGrid->getVisualizables(),
            $this->contextData()
        );

        return $this->page === null ? $query : $query->forPage($this->page['page'], $this->page['per_page']);
    }

    /**
     * The rows the row assertions see, keyed by prefixed field.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(): Collection
    {
        return $this->throughDataEndpoint ? $this->endpointRows() : $this->runQuery();
    }

    /**
     * The statement's rows, counted without hydrating, or the rows the data endpoint returns.
     */
    private function rowCount(): int
    {
        return $this->throughDataEndpoint
            ? $this->endpointRows()->count()
            : DB::table($this->buildQuery(), 'sub')->count();
    }

    /**
     * The rows the data endpoint returns for the current context, after it answers 200.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function endpointRows(): Collection
    {
        $data = $this->contextData();

        $response = $this->postToEndpoint($this->dataRouteName(), [
            'filter_sets' => $data->filterSets->map(fn (FilterSetData $filterSet): array => $filterSet->toArray())->values()->all(),
            'sorts' => $data->sorts->map(fn (SortData $sort): array => $sort->toArray())->values()->all(),
            ...$this->page ?? [],
        ])->assertOk();

        /** @var list<array<string, mixed>> $rows */
        $rows = $response->json('data');

        return collect($rows);
    }

    /**
     * The rows as the data endpoint returns them: the statement's results, then the grid's
     * hydrated columns filled on top.
     */
    private function runQuery(): Collection
    {
        return $this->dataGrid->hydrate($this->buildQuery()->get())
            ->map(fn ($row): array => (array) $row);
    }

    private function findColumn(string $field): array
    {
        $column = $this->findByField($this->dataGrid->getColumns(), $field);

        if ($column === null) {
            test()->fail("Column [{$field}] was not found in the DataGrid schema.");
        }

        return $column->toArray();
    }

    protected function visualization(): VisualizationContract
    {
        return $this->dataGrid;
    }
}
