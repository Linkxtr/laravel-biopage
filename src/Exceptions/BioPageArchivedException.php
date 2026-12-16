<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Exceptions;

use RuntimeException;

/**
 * Thrown when a requested bio page has been archived.
 */
final class BioPageArchivedException extends RuntimeException {}
