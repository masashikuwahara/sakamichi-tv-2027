<?php

declare(strict_types=1);

namespace App\Enums;

enum ExportFileType: string
{
    case CSV = 'csv';
    case XLSX = 'xlsx';
}
