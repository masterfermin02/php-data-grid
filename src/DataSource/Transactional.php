<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\DataSource;

use Closure;

/**
 * A source that can undo several writes if one of them fails.
 */
interface Transactional
{
    /**
     * @param  Closure(): void  $writes
     */
    public function transaction(Closure $writes): void;
}
