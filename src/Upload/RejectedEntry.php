<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Upload;

use RuntimeException;

/** The change can never be saved, so it is skipped and recorded. The message is stored for the user to read. */
class RejectedEntry extends RuntimeException {}
