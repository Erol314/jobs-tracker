<?php

namespace App\Ai;

use RuntimeException;

/** Raised when an AI API provider fails to complete a request. */
class LlmException extends RuntimeException {}
