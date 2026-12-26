<?php

declare(strict_types=1);

namespace App\Exception\BusinessRule;

use App\Exception\AppException;

/**
 * Thrown when a domain / business-rule pre-condition is violated.
 *
 * Examples: state-machine transition not allowed in current state,
 * self-approval attempted, incomplete record prevents progression.
 *
 * @see App\Exception\AppException
 */
final class BusinessRuleException extends AppException
{
    /**
     * @param string $message    Human-readable reason.
     * @param string|null $ruleCode  Machine-readable rule identifier (e.g. 'draft_required').
     * @param \Throwable|null $previous
     * @param array<string, scalar> $messageParams values for the translated text of this rule code
     */
    public function __construct(
        string $message,
        private readonly ?string $ruleCode = null,
        ?\Throwable $previous = null,
        private readonly array $messageParams = [],
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getRuleCode(): ?string
    {
        return $this->ruleCode;
    }

    /** @return array<string, scalar> */
    public function getMessageParams(): array
    {
        return $this->messageParams;
    }
}
