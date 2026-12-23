<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginVisualizations\Tests\Fixtures\DataGrids;

use Dashworthy\Visualizations\Data\SortData;
use Dashworthy\Visualizations\DataGrids\Abstracts\DataGrid;
use Dashworthy\Visualizations\DataGrids\Columns\Chip;
use Dashworthy\Visualizations\DataGrids\Columns\Number;
use Dashworthy\Visualizations\DataGrids\Columns\Text;
use Dashworthy\Visualizations\DataGrids\Enums\Severity;
use Dashworthy\Visualizations\Enums\SortOperator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A grid with what the schema carries beyond its fields: a header that differs from its field, a chip's meta, and
 * default sorts with a tiebreaker.
 */
class RosterDataGrid extends DataGrid
{
    public function getColumns(): Collection
    {
        return collect([
            Number::make('users.id', 'ID')->asRowKey()->hidden(),
            Text::make('users.name', 'Name')->header('Full name'),
            Chip::make('users.role', 'Role')
                ->severity(['admin' => Severity::PRIMARY, 'member' => Severity::SECONDARY])
                ->defaultsToSecondarySeverity(),
        ]);
    }

    public function getQuery(): Builder
    {
        return DB::table('users');
    }

    public function getDefaultSorts(): Collection
    {
        return collect([
            SortData::make('column_Name', SortOperator::ASC),
            SortData::make('column_ID', SortOperator::DESC),
        ]);
    }
}
