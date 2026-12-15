<?php
declare(strict_types=1);

namespace Ayu\Core;

use RuntimeException;

final class HttpException extends RuntimeException
{
    public function __construct(public readonly int $status, string $message = '')
    {
        parent::__construct($message ?: match ($status) {
            403 => 'You do not have permission to open this page.',
            404 => 'The page or record was not found.',
            405 => 'This action must be submitted from a form.',
            419 => 'Your form expired. Reload the page and try again.',
            default => 'Something went wrong.',
        });
    }
}
