<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Exceptions;

use RuntimeException;

/**
 * Thrown when bio block attributes, URL scheme, schedule, or payload fail validation.
 */
final class InvalidBlockException extends RuntimeException {}
