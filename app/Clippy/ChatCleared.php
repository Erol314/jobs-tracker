<?php

declare(strict_types=1);

namespace App\Clippy;

use RuntimeException;

/** The owner cleared the chat while an answer was being written: nobody waits for it any more. */
class ChatCleared extends RuntimeException {}
