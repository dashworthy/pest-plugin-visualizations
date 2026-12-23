<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginVisualizations\Tests\Fixtures\DataGrids;

use Dashworthy\Visualizations\Data\SortData;
use Dashworthy\Visualizations\Enums\SortOperator;
use Illuminate\Support\Collection;

/**
 * Declares its default sort by the unprefixed field. The schema sends it as declared, and the data endpoint matches a
 * sort only against prefixed fields, so the grid's rows are never sorted by it.
 */
class UnprefixedSortUserDataGrid extends UserDataGrid
{
    public function getDefaultSorts(): Collection
    {
        return collect([
            SortData::make('Name', SortOperator::DESC),
        ]);
    }
}
