<?php
declare(strict_types=1);

namespace App\Core;

/** Ends the request with an HTTP error page (403, 404, 419 ...). */
final class HttpException extends \RuntimeException
{
    public int $status;

    public function __construct(int $status, string $message = '')
    {
        parent::__construct($message);
        $this->status = $status;
    }
}
