<?php
declare(strict_types=1);

namespace Ayu\Core;

final class ValidationException extends DomainException
{
    /** @param array<string,string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }
}
