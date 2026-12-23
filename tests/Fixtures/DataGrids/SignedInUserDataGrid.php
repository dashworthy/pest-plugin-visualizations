<?php

declare(strict_types=1);

namespace Dashworthy\PestPluginVisualizations\Tests\Fixtures\DataGrids;

use Dashworthy\Visualizations\DataGrids\Abstracts\DataGrid;
use Dashworthy\Visualizations\DataGrids\Columns\Number;
use Dashworthy\Visualizations\DataGrids\Columns\Text;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Only the signed-in user's own row, as a grid of a person's own records is.
 */
class SignedInUserDataGrid extends DataGrid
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
        $id = Auth::id();

        if ($id === null) {
            throw new LogicException(static::class.' lists the signed-in user\'s row, so it needs someone signed in.');
        }

        return DB::table('users')->where('users.id', $id);
    }
}
