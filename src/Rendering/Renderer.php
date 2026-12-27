<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Rendering;

interface Renderer
{
    public function render(GridView $view): string;
}
