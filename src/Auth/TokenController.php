<?php

declare(strict_types=1);

namespace YourVendor\PowerSync\Auth;

class TokenController
{
    public function __invoke(): never
    {
        abort(501);
    }
}
