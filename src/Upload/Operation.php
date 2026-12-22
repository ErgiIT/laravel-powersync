<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Upload;

enum Operation: string
{
    case Put = 'PUT';
    case Patch = 'PATCH';
    case Delete = 'DELETE';
}
