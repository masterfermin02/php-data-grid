<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid;

enum FilterOperator
{
    case Equals;
    case Contains;
    case AtLeast;
    case AtMost;
    case Before;
}
