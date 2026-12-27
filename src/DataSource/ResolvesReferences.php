<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\DataSource;

use Masterfermin02\DataGrid\Reference;

/**
 * A source that can read the tables its columns refer to. It must also search
 * and sort the columns in Criteria::$references by their label.
 */
interface ResolvesReferences extends DataSource
{
    /**
     * Labels sorted by text, for some keys or for every row in the reference's scope.
     *
     * @param  list<scalar>|null  $keys
     * @return array<int|string, string> key => label
     */
    public function referenceLabels(Reference $reference, ?array $keys = null): array;
}
