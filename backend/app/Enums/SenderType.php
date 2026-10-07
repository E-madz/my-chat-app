<?php

namespace App\Enums;

enum SenderType: string
{
    case Visitor = 'visitor';
    case Operator = 'operator';
    case System = 'system';
}
