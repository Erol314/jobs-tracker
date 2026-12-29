<?php

declare(strict_types=1);

namespace App\Usage;

use RuntimeException;

/** Anthropic's price page could not be read, or what it says looks wrong. The prices stay as they were. */
final class PriceListError extends RuntimeException {}
