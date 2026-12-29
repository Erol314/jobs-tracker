<?php

declare(strict_types=1);

namespace App\Enums;

enum HiringRoute: string
{
    case LocalEmployee = 'local_employee';
    case Contractor = 'contractor';
    case Eor = 'eor';
}
