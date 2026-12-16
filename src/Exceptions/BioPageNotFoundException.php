<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Exceptions;

use RuntimeException;

/**
 * Thrown when a requested bio page handle does not exist or is unpublished.
 */
final class BioPageNotFoundException extends RuntimeException {}
