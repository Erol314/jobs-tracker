<?php

declare(strict_types=1);

namespace App\Ai;

use RuntimeException;

/** A call to the AI failed. The message says why in words the owner can act on; the provider's own error is kept. */
final class LlmException extends RuntimeException {}
