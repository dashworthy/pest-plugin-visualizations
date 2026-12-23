<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginVisualizations\Testers;

use Closure;
use Dashworthy\PestPluginVisualizations\Concerns\AssertsVisualizationEndpoints;
use Dashworthy\PestPluginVisualizations\Concerns\ResolvesVisualizableFields;
use Dashworthy\Visualizations\Contracts\VisualizationContract;
use Dashworthy\Visualizations\Data\SortData;
use Dashworthy\Visualizations\Data\VisualizationData;
use Dashworthy\Visualizations\DataGrids\Abstracts\Column;
use Dashworthy\Visualizations\DataGrids\Abstracts\DataGrid;
use Dashworthy\Visualizations\Enums\SortOperator;
use Dashworthy\Visualizations\Query\GenerateVisualizationQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DataGridTester
{
    use AssertsVisualizationEndpoints;
    use ResolvesVisualizableFields;

    private DataGrid $dataGrid;

    private VisualizationData $visualizationData;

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
        $this->visualizationData = new VisualizationData;
        $configure($this->visualizationData);

        return $this;
    }

    public function usingSorts(Closure $configure): static
    {
        $this->visualizationData = new VisualizationData;
        $configure($this->visualizationData);

        return $this;
    }

    public function assertRowCount(int $expected): static
    {
        $count = DB::table($this->buildQuery(), 'sub')->count();
        expect($count)->toBe($expected);

        return $this;
    }

    public function assertNoResults(): static
    {
        $count = DB::table($this->buildQuery(), 'sub')->count();
        expect($count)->toBe(0);

        return $this;
    }

    public function assertRowMatches(array $expected): static
    {
        $results = $this->runQuery();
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
        $results = $this->runQuery();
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

    private function buildQuery(): Builder
    {
        $visualizables = $this->dataGrid->getVisualizables();
        $this->resolveVisualizationData($this->visualizationData, $visualizables);

        return GenerateVisualizationQuery::make()->handle(
            $this->dataGrid->getQuery(),
            $visualizables,
            $this->visualizationData
        );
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
