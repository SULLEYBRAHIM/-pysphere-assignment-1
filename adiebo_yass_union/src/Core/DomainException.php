<?php
declare(strict_types=1);

namespace Ayu\Core;

use RuntimeException;

/**
 * A business rule was broken (e.g. confirming your own payment). The message is
 * safe to show to the user.
 */
class DomainException extends RuntimeException
{
}
