<?php

namespace App\Enums;

enum ExportStatus: string
{
    case Pending = 'pending';
    case Success = 'success';
    case Failed = 'failed';
}
