<?php

declare(strict_types=1);

use Dashworthy\PestPluginVisualizations\Tests\Fixtures\DataGrids\UserDataGrid;
use Dashworthy\Visualizations\FilterOperations\Equality\LessThan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\AssertionFailedError;

use function Dashworthy\PestPluginVisualizations\dataGrid;

beforeEach(function (): void {
    DB::table('users')->insert([
        ['name' => 'Ada Lovelace', 'email' => 'ada@example.test', 'created_at' => now(), 'updated_at' => now()],
    ]);

    Route::dataGrid(UserDataGrid::class);
    Route::getRoutes()->refreshNameLookups();
});

/*
 | The data endpoint validates that in and notIn are given a list, so this
 | passes only because those two operators are sent the list value.
 */
it('asserts every filter operator on every column and floating filter answers', function (): void {
    dataGrid(UserDataGrid::class)->assertFiltersServed();
});

it('sends the given value, and the given list to in and notIn', function (): void {
    dataGrid(UserDataGrid::class)->assertFiltersServed('2026-12-22', ['2026-12-22', null]);
});

/*
 | An operator no configured filter operation handles makes the query throw,
 | so the endpoint answers 500 for it alone.
 */
it('fails naming the field and operator whose filter does not answer', function (): void {
    config()->set('visualizations.filters', array_values(array_diff(config('visualizations.filters'), [LessThan::class])));

    expect(fn () => dataGrid(UserDataGrid::class)->assertFiltersServed())
        ->toThrow(AssertionFailedError::class, 'Filtering [column_ID] with [lt]');
});
