<?php

declare(strict_types=1);

use Dashworthy\PestPluginVisualizations\Tests\Fixtures\DataGrids\RosterDataGrid;
use Dashworthy\PestPluginVisualizations\Tests\Fixtures\DataGrids\UnprefixedSortUserDataGrid;
use Dashworthy\PestPluginVisualizations\Tests\Fixtures\DataGrids\UserDataGrid;
use Dashworthy\Visualizations\Enums\SortOperator;
use PHPUnit\Framework\AssertionFailedError;

use function Dashworthy\PestPluginVisualizations\dataGrid;

// --- Columns, in order ---

it('asserts the columns by field, in order', function (): void {
    dataGrid(RosterDataGrid::class)->assertColumns(['ID', 'Name', 'Role']);
});

it('asserts each column\'s header with its field, in order', function (): void {
    dataGrid(RosterDataGrid::class)->assertColumns(['ID' => 'ID', 'Name' => 'Full name', 'Role' => 'Role']);
});

it('asserts the columns by the prefixed fields the schema sends', function (): void {
    dataGrid(RosterDataGrid::class)->assertColumns(['column_ID' => 'ID', 'column_Name' => 'Full name', 'column_Role' => 'Role']);
});

it('fails assertColumns when the columns are in another order', function (): void {
    expect(fn () => dataGrid(RosterDataGrid::class)->assertColumns(['Name', 'ID', 'Role']))
        ->toThrow(AssertionFailedError::class);
});

it('fails assertColumns when a header differs', function (): void {
    expect(fn () => dataGrid(RosterDataGrid::class)->assertColumns(['ID' => 'ID', 'Name' => 'Name', 'Role' => 'Role']))
        ->toThrow(AssertionFailedError::class);
});

it('fails assertColumns when the grid has a column the list leaves out', function (): void {
    expect(fn () => dataGrid(RosterDataGrid::class)->assertColumns(['ID', 'Name']))
        ->toThrow(AssertionFailedError::class);
});

// --- Column meta ---

/*
 | The schema endpoint sends a chip's severities as their values, so the
 | assertion compares the meta as the page receives it, not as PHP enums.
 */
it('asserts a column\'s meta as the schema sends it', function (): void {
    dataGrid(RosterDataGrid::class)->assertColumnMeta('Role', [
        'severity' => ['admin' => 'primary', 'member' => 'secondary'],
        'default_severity' => 'secondary',
    ]);
});

it('asserts part of a column\'s meta', function (): void {
    dataGrid(RosterDataGrid::class)->assertColumnMeta('Role', ['default_severity' => 'secondary']);
});

it('fails assertColumnMeta when a value differs', function (): void {
    expect(fn () => dataGrid(RosterDataGrid::class)->assertColumnMeta('Role', ['default_severity' => 'primary']))
        ->toThrow(AssertionFailedError::class);
});

it('fails assertColumnMeta for a key the meta does not hold', function (): void {
    expect(fn () => dataGrid(RosterDataGrid::class)->assertColumnMeta('Name', ['severity' => []]))
        ->toThrow(AssertionFailedError::class);
});

it('fails assertColumnMeta for a column the grid does not have', function (): void {
    expect(fn () => dataGrid(RosterDataGrid::class)->assertColumnMeta('Nickname', []))
        ->toThrow(AssertionFailedError::class, 'Column [Nickname] was not found');
});

// --- Default sorts ---

it('asserts the default sorts, in order', function (): void {
    dataGrid(RosterDataGrid::class)->assertDefaultSorts(['Name' => 'asc', 'ID' => SortOperator::DESC]);
});

it('asserts a grid with no default sorts', function (): void {
    dataGrid(UserDataGrid::class)->assertDefaultSorts([]);
});

it('fails assertDefaultSorts when a direction differs', function (): void {
    expect(fn () => dataGrid(RosterDataGrid::class)->assertDefaultSorts(['Name' => 'desc', 'ID' => 'desc']))
        ->toThrow(AssertionFailedError::class);
});

it('fails assertDefaultSorts when the sorts are in another order', function (): void {
    expect(fn () => dataGrid(RosterDataGrid::class)->assertDefaultSorts(['ID' => 'desc', 'Name' => 'asc']))
        ->toThrow(AssertionFailedError::class);
});

/*
 | The data endpoint matches a sort only against prefixed fields, so a default
 | sort declared as 'Name' never sorts the rows. It is compared as declared.
 */
it('fails assertDefaultSorts for a default sort on an unprefixed field, which the data endpoint ignores', function (): void {
    expect(fn () => dataGrid(UnprefixedSortUserDataGrid::class)->assertDefaultSorts(['Name' => 'desc']))
        ->toThrow(AssertionFailedError::class);
});
