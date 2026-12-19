<?php

declare(strict_types=1);

namespace PHPCensor\Exception;

use PHPCensor\Common\Exception\RuntimeException;

/**
 * The build ran longer than the configured maximum duration.
 */
class BuildTimeoutException extends RuntimeException
{
}
