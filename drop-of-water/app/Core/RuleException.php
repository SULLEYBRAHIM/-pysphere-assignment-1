<?php
declare(strict_types=1);

namespace App\Core;

/**
 * A business rule or validation failure with a message that is safe to show.
 * The front controller turns it into a flash message (or JSON) and sends the
 * person back to the form with what they typed.
 */
class RuleException extends \RuntimeException
{
    /** @var array<string,string> field name => message */
    public array $errors;

    public function __construct(string $message, array $errors = [])
    {
        parent::__construct($message);
        $this->errors = $errors;
    }
}
