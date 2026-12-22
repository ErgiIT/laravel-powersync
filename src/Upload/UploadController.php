<?php

declare(strict_types=1);

namespace YourVendor\PowerSync\Upload;

class UploadController
{
    public function __invoke(): never
    {
        // Must not return 2xx until uploads are saved: the device would drop its changes.
        abort(501);
    }
}
