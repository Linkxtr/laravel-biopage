<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Exceptions;

use RuntimeException;

/**
 * Thrown when bio page creation or update receives invalid status or unsafe URLs.
 */
final class InvalidBioPageException extends RuntimeException {}
