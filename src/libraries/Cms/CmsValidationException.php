<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\libraries\Cms;

/**
 * Thrown when a CMS schema or entry payload fails validation.
 */
final class CmsValidationException extends \RuntimeException
{
    /** @var array<string, string> */
    private array $errors;

    /**
     * @param array<string, string> $errors Field-keyed error messages.
     */
    public function __construct(string $message, array $errors = [])
    {
        parent::__construct($message);
        $this->errors = $errors;
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
