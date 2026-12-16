<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Exceptions;

use RuntimeException;

/**
 * Thrown when bio page theme configuration fails color or mode validation.
 */
final class InvalidThemeException extends RuntimeException {}
