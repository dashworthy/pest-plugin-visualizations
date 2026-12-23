<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginVisualizations\Tests\Fixtures\DataGrids;

use Dashworthy\Visualizations\Data\SortData;
use Dashworthy\Visualizations\DataGrids\Abstracts\DataGrid;
use Dashworthy\Visualizations\DataGrids\Columns\Number;
use Dashworthy\Visualizations\DataGrids\Columns\Text;
use Dashworthy\Visualizations\Enums\SortOperator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The users at the domain its route names, served at domains/{domain}/grids/domain-users.
 *
 * A grid's getQuery() takes no arguments, so a grid scoped to a parent resource reads it from the route. Its query
 * can only run inside a request to that route.
 */
class DomainUserDataGrid extends DataGrid
{
    public function getColumns(): Collection
    {
        return collect([
            Number::make('users.id', 'ID')->asRowKey(),
            Text::make('users.name', 'Name'),
        ]);
    }

    public function getQuery(): Builder
    {
        $domain = request()->route('domain');

        if (! is_string($domain)) {
            throw new LogicException(static::class.' is used only on the domains/{domain} routes.');
        }

        return DB::table('users')->where('users.email', 'like', '%@'.$domain);
    }

    public function getDefaultSorts(): Collection
    {
        return collect([
            SortData::make('column_Name', SortOperator::DESC),
        ]);
    }
}
