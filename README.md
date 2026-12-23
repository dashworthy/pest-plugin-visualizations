![pest-plugin-visualizations — Fluent Pest assertions for DataGrids, Charts and Metrics.](art/banner.svg)

[![Latest Version on Packagist](https://img.shields.io/packagist/v/dashworthy/pest-plugin-visualizations.svg?style=flat-square)](https://packagist.org/packages/dashworthy/pest-plugin-visualizations)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/dashworthy/pest-plugin-visualizations/tests.yml?branch=1.x&label=tests&style=flat-square)](https://github.com/dashworthy/pest-plugin-visualizations/actions/workflows/tests.yml?query=branch%3A1.x)
[![Total Downloads](https://img.shields.io/packagist/dt/dashworthy/pest-plugin-visualizations.svg?style=flat-square)](https://packagist.org/packages/dashworthy/pest-plugin-visualizations)

A [Pest](https://pestphp.com) plugin for testing [Dashworthy Visualizations](https://github.com/dashworthy/visualizations) — expressive, chainable assertions for DataGrids, Charts, and Metrics.

## Installation

```bash
composer require dashworthy/pest-plugin-visualizations --dev
```

| Requirement | Version |
|---|---|
| PHP | 8.4 or later |
| Pest | 4 or 5 |
| Laravel | 13, as dashworthy/visualizations 1.x requires |
| dashworthy/visualizations | 1.x |

## Usage

The plugin exposes three namespaced functions — `dataGrid()`, `chart()`, and `metric()` — that each return a fluent tester. All assertion methods are chainable and return the tester instance.

### DataGrid

```php
use function Dashworthy\PestPluginVisualizations\dataGrid;

it('has the expected schema', function () {
    dataGrid(UserDataGrid::class)
        ->assertColumnCount(3)
        ->assertHasColumn('ID')
        ->assertHasColumn('Name')
        ->assertHasColumn('Email')
        ->assertMissingColumn('Password')
        ->assertColumnIsRowKey('ID')
        ->assertColumnIsSortable('Name')
        ->assertColumnIsFilterable('Email')
        ->assertColumnIsVisible('Name')
        ->assertHasFloatingFilter('Joined On')
        ->assertMissingFloatingFilter('Created At');
});
```

#### Schema assertions

| Method | Description |
|---|---|
| `assertHasColumn(string $field)` | Assert a column with the given field name exists |
| `assertMissingColumn(string $field)` | Assert no column with the given field name exists |
| `assertColumnCount(int $count)` | Assert the total number of columns |
| `assertColumnIsSortable(string $field)` | Assert the column is sortable |
| `assertColumnIsNotSortable(string $field)` | Assert the column is not sortable |
| `assertColumnIsFilterable(string $field)` | Assert the column is filterable |
| `assertColumnIsNotFilterable(string $field)` | Assert the column is not filterable |
| `assertColumnIsVisible(string $field)` | Assert the column is visible (not hidden) |
| `assertColumnIsHidden(string $field)` | Assert the column is hidden |
| `assertColumnIsRowKey(string $field)` | Assert the column is marked as the row key |
| `assertColumnIsHydrated(string $field)` | Assert the column was declared with a hydrator in place of SQL, so it is filled after the page is fetched |
| `assertHasFloatingFilter(string $field)` | Assert a floating filter with the given field name exists |
| `assertMissingFloatingFilter(string $field)` | Assert no floating filter with the given field name exists |
| `assertColumns(array $columns)` | Assert the grid's columns are exactly these, in this order. A list names the fields; a map of field ⇒ header names each header too |
| `assertColumnMeta(string $field, array $meta)` | Assert the column's meta holds these keys and values, as the schema endpoint sends them (a chip's severities as their values) |
| `assertDefaultSorts(array $sorts)` | Assert the grid's default sorts are exactly these, in this order, as field ⇒ `'asc'`, `'desc'` or a `SortOperator`. A default sort the grid declares by an unprefixed field, which the data endpoint ignores, fails |

```php
it('names its columns, chips and default sorts', function () {
    dataGrid(PersonDataGrid::class)
        ->assertColumns(['Id' => 'Id', 'Name' => 'Name', 'Email' => 'Email', 'Install role' => 'Install role', 'Added' => 'Added'])
        ->assertColumnMeta('Install role', [
            'severity' => ['admin' => 'primary', 'member' => 'secondary'],
            'default_severity' => 'secondary',
        ])
        ->assertDefaultSorts(['Added' => 'desc', 'Id' => 'desc']);
});
```

#### Data assertions

Use `usingFilterSets()` and `usingSorts()` to configure the query context before asserting on results. Each call starts a new context: its filter sets and sorts, every row, and no default sorts. `usingDefaultSorts()` and `usingPage()` change the current context, so call them after.

```php
use Dashworthy\Visualizations\Builders\FilterBuilder;
use Dashworthy\Visualizations\Data\VisualizationData;
use function Dashworthy\PestPluginVisualizations\dataGrid;

it('filters results correctly', function () {
    DB::table('users')->insert([
        ['name' => 'Andrew', 'email' => 'andrew@example.com'],
        ['name' => 'John',   'email' => 'john@example.com'],
    ]);

    dataGrid(UserDataGrid::class)
        ->usingFilterSets(fn (VisualizationData $data) => $data->addAndFilterSet(
            fn (FilterBuilder $b) => $b->contains('Name', 'Andrew')
        ))
        ->assertRowCount(1)
        ->assertRowMatches(['Name' => 'Andrew'])
        ->assertRowMissing(['Name' => 'John']);
});

it('sorts results correctly', function () {
    DB::table('users')->insert([
        ['name' => 'Zara',   'email' => 'zara@example.com'],
        ['name' => 'Andrew', 'email' => 'andrew@example.com'],
    ]);

    dataGrid(UserDataGrid::class)
        ->usingSorts(fn (VisualizationData $data) => $data->addSortAsc('Name'))
        ->assertRowMatches(['Name' => 'Andrew']);
});
```

| Method | Description |
|---|---|
| `usingFilterSets(Closure $configure)` | Configure filter context for subsequent data assertions |
| `usingSorts(Closure $configure)` | Configure sort context for subsequent data assertions |
| `usingDefaultSorts()` | Sort by the grid's own default sorts, as declared, as its page does with its first data request. Keeps the context's filter sets |
| `usingPage(int $page, int $perPage)` | See only the rows of one page, as the data endpoint pages them |
| `usingDataEndpoint()` | Read the rows from the grid's data endpoint instead of running its query in the test (see below) |
| `assertRowCount(int $expected)` | Assert the number of rows returned |
| `assertNoResults()` | Assert the query returns no rows |
| `assertRowMatches(array $expected)` | Assert at least one row matches all given key/value pairs, compared loosely as `toMatchArray()` compares |
| `assertRowMissing(array $expected)` | Assert no row matches all given key/value pairs |
| `assertColumnValues(string $field, array $values)` | Assert the column's values across the rows are exactly these, in row order, compared strictly as `toBe()` compares (a `null` is not `''`, a `0` is not `null`) |

The row assertions see each row as the data endpoint returns it: the grid's hydrated columns are filled after the statement runs, so a column declared with a hydrator can be matched like any other column. `assertRowCount()` and `assertNoResults()` count the statement's rows and do not hydrate.

```php
it('lists the newest first, each person once across pages', function () {
    $ids = User::query()->orderByDesc('created_at')->orderByDesc('id')->pluck('id')->all();

    $grid = dataGrid(PersonDataGrid::class)->usingDefaultSorts();

    foreach ([1, 2, 3] as $page) {
        $grid->usingPage($page, 25)->assertColumnValues('Id', array_slice($ids, ($page - 1) * 25, 25));
    }
});
```

##### Through the data endpoint

By default the data assertions run the grid's query in the test. A query that reads the request, such as the project a `projects/{project}` route binds or the signed-in user, can only run inside a request to the grid's route. `usingDataEndpoint()` makes every data assertion post the current filter sets, sorts and page to the data endpoint, with `actingAs()`, `withSession()` and `withRouteParameters()` (see [Endpoints](#endpoints)), and read the rows it returns. Each request must answer 200, and the rows have the types the page gets from JSON. Without `usingPage()`, the endpoint's own page size applies, and `assertRowCount()` counts the rows of that page.

```php
it('lists only the members of the project in the route', function () {
    dataGrid(MemberDataGrid::class)
        ->actingAs($manager)
        ->withRouteParameters(['project' => 'acme-api'])
        ->usingDataEndpoint()
        ->usingDefaultSorts()
        ->assertColumnValues('Name', ['Dana', 'Sam']);
});
```

---

### Chart

```php
use function Dashworthy\PestPluginVisualizations\chart;

it('has the expected schema', function () {
    chart(RevenueChart::class)
        ->assertHasLabel('date')
        ->assertHasDataset('revenue')
        ->assertHasDataset('refunds')
        ->assertDatasetCount(2)
        ->assertMissingDataset('costs')
        ->assertMissingFloatingFilter('date_range');
});
```

#### Schema assertions

| Method | Description |
|---|---|
| `assertHasLabel(string $field)` | Assert the chart has a label with the given field name |
| `assertHasNoLabel()` | Assert the chart uses `NullLabel` (no label) |
| `assertHasDataset(string $field)` | Assert a dataset with the given field name exists |
| `assertMissingDataset(string $field)` | Assert no dataset with the given field name exists |
| `assertDatasetCount(int $count)` | Assert the total number of datasets |
| `assertHasFloatingFilter(string $field)` | Assert a floating filter with the given field name exists |
| `assertMissingFloatingFilter(string $field)` | Assert no floating filter with the given field name exists |

#### Data assertions

```php
use Dashworthy\Visualizations\Builders\FilterBuilder;
use Dashworthy\Visualizations\Data\VisualizationData;
use function Dashworthy\PestPluginVisualizations\chart;

it('returns chart data for a specific date', function () {
    DB::table('orders')->insert([
        ['order_date' => '2024-01-01', 'total' => 100.00, 'refunds' => 0.00],
        ['order_date' => '2024-01-02', 'total' => 200.00, 'refunds' => 10.00],
    ]);

    chart(RevenueChart::class)
        ->usingFilterSets(fn (VisualizationData $data) => $data->addAndFilterSet(
            fn (FilterBuilder $b) => $b->equals('date', '2024-01-01')
        ))
        ->assertResultCount(1)
        ->assertResultContains(['date' => '2024-01-01'])
        ->assertResultMissing(['date' => '2024-01-02']);
});
```

| Method | Description |
|---|---|
| `usingFilterSets(Closure $configure)` | Configure filter context for subsequent data assertions |
| `usingSorts(Closure $configure)` | Configure sort context for subsequent data assertions |
| `assertResultCount(int $count)` | Assert the number of result rows |
| `assertNoResults()` | Assert the query returns no results |
| `assertResultContains(array $expected)` | Assert at least one result row matches all given key/value pairs |
| `assertResultMissing(array $expected)` | Assert no result row matches all given key/value pairs |

---

### Metric

```php
use function Dashworthy\PestPluginVisualizations\metric;

it('has the expected schema', function () {
    metric(RevenueMetric::class)
        ->assertHasValue('revenue')
        ->assertMissingFloatingFilter('date_range');
});
```

#### Schema assertions

| Method | Description |
|---|---|
| `assertHasValue(string $field)` | Assert the metric's value has the given field name |
| `assertHasFloatingFilter(string $field)` | Assert a floating filter with the given field name exists |
| `assertMissingFloatingFilter(string $field)` | Assert no floating filter with the given field name exists |

#### Data assertions

```php
use Dashworthy\Visualizations\Builders\FilterBuilder;
use Dashworthy\Visualizations\Data\VisualizationData;
use function Dashworthy\PestPluginVisualizations\metric;

it('aggregates revenue correctly', function () {
    DB::table('orders')->insert([
        ['order_date' => '2024-01-01', 'total' => 100.00],
        ['order_date' => '2024-01-02', 'total' => 200.00],
        ['order_date' => '2024-01-03', 'total' =>  50.00],
    ]);

    metric(RevenueMetric::class)->assertAggregateEquals(350.0);
});

it('filters the aggregate via floating filter', function () {
    DB::table('orders')->insert([
        ['order_date' => '2024-01-01', 'total' => 100.00],
        ['order_date' => '2024-01-02', 'total' => 200.00],
    ]);

    metric(RevenueWithFloatingFiltersMetric::class)
        ->usingFilterSets(fn (VisualizationData $data) => $data->addAndFilterSet(
            fn (FilterBuilder $b) => $b->equals('date_range', '2024-01-01')
        ))
        ->assertAggregateEquals(100.0);
});
```

| Method | Description |
|---|---|
| `usingFilterSets(Closure $configure)` | Configure filter context for subsequent data assertions |
| `assertAggregateEquals(mixed $expected)` | Assert the aggregate value equals the expected value |
| `assertAggregateNull()` | Assert the aggregate value is null |

---

### Endpoints

Every tester also asserts the two routes its visualization is served over: `.schema` and `.data`, as `Route::dataGrid()`, `Route::chart()` and `Route::metric()` register them. No route name is passed in. The tester finds the routes registered for the class, so a visualization registered inside a named route group is found under the group's name.

```php
use function Dashworthy\PestPluginVisualizations\dataGrid;

// Route::prefix('projects/{project}')->name('projects.')->group(fn () => Route::dataGrid(MemberDataGrid::class));

it('serves the members grid to the project\'s members only', function () {
    dataGrid(MemberDataGrid::class)
        ->actingAs($member)
        ->withRouteParameters(['project' => $project])
        ->assertEndpointsServed()
        ->actingAs($outsider)
        ->assertEndpointsForbidden()
        ->assertEndpointsRefuseGuests();
});
```

| Method | Description |
|---|---|
| `actingAs(Authenticatable $user, ?string $guard = null)` | Authenticate the requests the tester makes |
| `withSession(array $session)` | Session state the endpoints' middleware reads |
| `asGuest()` | Drop the actor, so the requests are a guest's |
| `withRouteParameters(array $parameters)` | Parameters the endpoints' routes take, passed to `route()` for every request, such as `['project' => $project]` for a grid registered in `Route::prefix('projects/{project}')` |
| `schemaRouteName()` / `dataRouteName()` | The endpoints' route names: the names of the routes registered for the class, or `getRouteName().'.schema'` and `'.data'` when it is not registered |
| `assertSchemaServed()` | Assert the schema endpoint answers 200 for this visualization |
| `assertDataServed(array $payload = ['per_page' => 50, 'page' => 1])` | Assert the data endpoint answers 200 with a paginated payload |
| `assertEndpointsServed()` | Assert both of the above |
| `assertSchemaForbidden()` / `assertDataForbidden()` / `assertEndpointsForbidden()` | Assert the endpoints answer 403 |
| `assertEndpointsRefuseGuests()` | Assert neither endpoint answers a guest with 200 |
| `assertDeclaresPermission(?string $permission = null)` | Assert the visualization declares the permission its endpoints authorise with |
| `assertFiltersServed(mixed $value = '1', ?array $listValue = null)` | DataGrid only. Assert the data endpoint answers 200 to each `FilterOperator` on each column and floating filter. `in` and `notIn` are sent `$listValue`, by default `[null, $value]`. A failure names the field and the operator |

## Testing

```bash
composer test
```

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
