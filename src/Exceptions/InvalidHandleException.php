<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Exceptions;

use RuntimeException;

/**
 * Thrown when a bio page handle violates format or reserved-handle rules.
 */
final class InvalidHandleException extends RuntimeException {}
