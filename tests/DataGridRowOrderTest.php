<?php

declare(strict_types=1);

use Dashworthy\PestPluginVisualizations\Tests\Fixtures\DataGrids\RosterDataGrid;
use Dashworthy\Visualizations\Builders\FilterBuilder;
use Dashworthy\Visualizations\Data\VisualizationData;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\AssertionFailedError;

use function Dashworthy\PestPluginVisualizations\dataGrid;

beforeEach(function (): void {
    DB::table('users')->insert([
        ['id' => 1, 'name' => 'Grace', 'email' => 'grace@example.test', 'role' => 'member'],
        ['id' => 2, 'name' => 'Ada', 'email' => 'ada@example.test', 'role' => 'admin'],
        ['id' => 3, 'name' => 'Zara', 'email' => 'zara@example.test', 'role' => null],
        ['id' => 4, 'name' => 'Ada', 'email' => 'ada.b@example.test', 'role' => 'member'],
    ]);
});

$byId = fn (VisualizationData $data) => $data->addSortAsc('ID');

// --- A column's values, in row order ---

it('asserts a column\'s values in row order', function () use ($byId): void {
    dataGrid(RosterDataGrid::class)
        ->usingSorts($byId)
        ->assertColumnValues('Name', ['Grace', 'Ada', 'Zara', 'Ada']);
});

it('fails assertColumnValues when the rows are in another order', function () use ($byId): void {
    $tester = dataGrid(RosterDataGrid::class)->usingSorts($byId);

    expect(fn () => $tester->assertColumnValues('Name', ['Ada', 'Ada', 'Grace', 'Zara']))
        ->toThrow(AssertionFailedError::class);
});

it('fails assertColumnValues when the rows are more than the values', function () use ($byId): void {
    $tester = dataGrid(RosterDataGrid::class)->usingSorts($byId);

    expect(fn () => $tester->assertColumnValues('Name', ['Grace', 'Ada', 'Zara']))
        ->toThrow(AssertionFailedError::class);
});

/*
 | assertRowMatches() compares loosely, as toMatchArray() does, so null matches
 | ''. A list of a column's values is compared as toBe() compares it.
 */
it('compares a column\'s values strictly, so a null is not an empty string', function () use ($byId): void {
    $tester = dataGrid(RosterDataGrid::class)->usingSorts($byId);

    $tester->assertColumnValues('Role', ['member', 'admin', null, 'member']);

    expect(fn () => $tester->assertColumnValues('Role', ['member', 'admin', '', 'member']))
        ->toThrow(AssertionFailedError::class);
});

it('fails assertColumnValues for a field the rows do not hold', function (): void {
    expect(fn () => dataGrid(RosterDataGrid::class)->assertColumnValues('Nickname', []))
        ->toThrow(AssertionFailedError::class, 'Column [Nickname] was not found');
});

// --- The grid's default sorts ---

it('sorts the rows by the grid\'s default sorts, in order', function (): void {
    dataGrid(RosterDataGrid::class)
        ->usingDefaultSorts()
        ->assertColumnValues('ID', [4, 2, 1, 3]);
});

it('keeps the filter sets the default sorts are added to', function (): void {
    dataGrid(RosterDataGrid::class)
        ->usingFilterSets(fn (VisualizationData $data) => $data->addAndFilterSet(
            fn (FilterBuilder $filters) => $filters->equals('Name', 'Ada')
        ))
        ->usingDefaultSorts()
        ->assertColumnValues('ID', [4, 2]);
});

// --- Pages ---

it('asserts the rows of one page', function (): void {
    dataGrid(RosterDataGrid::class)
        ->usingDefaultSorts()
        ->usingPage(2, 3)
        ->assertRowCount(1)
        ->assertColumnValues('ID', [3])
        ->usingPage(1, 3)
        ->assertRowCount(3)
        ->assertColumnValues('ID', [4, 2, 1])
        ->usingPage(3, 3)
        ->assertNoResults();
});

it('starts a new context, with every row, when the filter sets or sorts are replaced', function () use ($byId): void {
    dataGrid(RosterDataGrid::class)
        ->usingDefaultSorts()
        ->usingPage(2, 3)
        ->usingSorts($byId)
        ->assertColumnValues('ID', [1, 2, 3, 4]);
});
