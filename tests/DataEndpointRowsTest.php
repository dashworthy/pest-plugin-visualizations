<?php

declare(strict_types=1);

use Dashworthy\PestPluginVisualizations\Tests\Fixtures\DataGrids\DomainUserDataGrid;
use Dashworthy\PestPluginVisualizations\Tests\Fixtures\DataGrids\SignedInUserDataGrid;
use Dashworthy\PestPluginVisualizations\Tests\Fixtures\Middleware\RefusesWithStatus;
use Dashworthy\Visualizations\Builders\FilterBuilder;
use Dashworthy\Visualizations\Data\VisualizationData;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\AssertionFailedError;

use function Dashworthy\PestPluginVisualizations\dataGrid;

/**
 * Register the route-scoped fixture grid at domains/{domain}/grids/domain-users/…, named domains.grids.domain-users.….
 */
function registerDomainUserDataGridRoutes(?string $middleware = null): void
{
    Route::prefix('domains/{domain}')
        ->name('domains.')
        ->middleware($middleware === null ? [] : [$middleware])
        ->group(fn () => Route::dataGrid(DomainUserDataGrid::class));

    Route::getRoutes()->refreshNameLookups();
}

beforeEach(function (): void {
    DB::table('users')->insert([
        ['id' => 1, 'name' => 'Ada', 'email' => 'ada@example.test'],
        ['id' => 2, 'name' => 'Grace', 'email' => 'grace@example.test'],
        ['id' => 3, 'name' => 'Linus', 'email' => 'linus@kernel.test'],
    ]);
});

/*
 | The grid reads its domain from the route, so its query runs only inside a
 | request to that route. Read through the data endpoint, the row assertions
 | see what the page does: the route, its middleware and bindings, the actor.
 */
it('reads the rows of a grid scoped to its route from its data endpoint', function (): void {
    registerDomainUserDataGridRoutes();

    dataGrid(DomainUserDataGrid::class)
        ->withRouteParameters(['domain' => 'example.test'])
        ->usingDataEndpoint()
        ->assertRowCount(2)
        ->assertRowMatches(['ID' => 1, 'Name' => 'Ada'])
        ->assertRowMissing(['Name' => 'Linus'])
        ->withRouteParameters(['domain' => 'nowhere.test'])
        ->assertNoResults();
});

it('sends the filter sets and sorts to the data endpoint', function (): void {
    registerDomainUserDataGridRoutes();

    dataGrid(DomainUserDataGrid::class)
        ->withRouteParameters(['domain' => 'example.test'])
        ->usingDataEndpoint()
        ->usingSorts(fn (VisualizationData $data) => $data->addSortAsc('Name'))
        ->assertColumnValues('Name', ['Ada', 'Grace'])
        ->usingFilterSets(fn (VisualizationData $data) => $data->addAndFilterSet(
            fn (FilterBuilder $filters) => $filters->equals('Name', 'Grace')
        ))
        ->assertColumnValues('Name', ['Grace']);
});

it('sends the grid\'s default sorts and the page to the data endpoint', function (): void {
    registerDomainUserDataGridRoutes();

    dataGrid(DomainUserDataGrid::class)
        ->withRouteParameters(['domain' => 'example.test'])
        ->usingDataEndpoint()
        ->usingDefaultSorts()
        ->assertColumnValues('Name', ['Grace', 'Ada'])
        ->usingPage(2, 1)
        ->assertRowCount(1)
        ->assertColumnValues('Name', ['Ada']);
});

it('reads the rows as the user the tester acts as', function (): void {
    Route::dataGrid(SignedInUserDataGrid::class);
    Route::getRoutes()->refreshNameLookups();

    $grace = (new User)->forceFill(['id' => 2, 'name' => 'Grace', 'email' => 'grace@example.test']);

    dataGrid(SignedInUserDataGrid::class)
        ->actingAs($grace)
        ->usingDataEndpoint()
        ->assertColumnValues('Name', ['Grace']);
});

it('fails when the data endpoint does not answer 200', function (): void {
    registerDomainUserDataGridRoutes(RefusesWithStatus::class.':403');

    $tester = dataGrid(DomainUserDataGrid::class)
        ->withRouteParameters(['domain' => 'example.test'])
        ->usingDataEndpoint();

    expect(fn () => $tester->assertRowCount(2))
        ->toThrow(AssertionFailedError::class, 'Expected response status code [200] but received 403');
});
