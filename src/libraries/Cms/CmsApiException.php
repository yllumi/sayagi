<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\libraries\Cms;

/**
 * API error carrying the HTTP status, machine-readable code and field errors.
 */
final class CmsApiException extends \RuntimeException
{
    /**
     * @param array<string,string> $errors
     */
    public function __construct(
        string $message,
        private int $status = 400,
        private string $errorCode = 'bad_request',
        private array $errors = []
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string,string>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
