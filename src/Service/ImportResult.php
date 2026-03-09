<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Value object that accumulates the outcome of a CSV import run.
 */
final class ImportResult
{
    /** @var array<int, array{row: int, sku: string}> */
    private array $successes = [];

    /** @var array<int, array{row: int, message: string}> */
    private array $errors = [];

    public function addSuccess(int $row, string $sku): void
    {
        $this->successes[] = ['row' => $row, 'sku' => $sku];
    }

    public function addError(int $row, string $message): void
    {
        $this->errors[] = ['row' => $row, 'message' => $message];
    }

    public function getSuccessCount(): int
    {
        return count($this->successes);
    }

    public function getErrorCount(): int
    {
        return count($this->errors);
    }

    /** @return array<int, array{row: int, sku: string}> */
    public function getSuccesses(): array
    {
        return $this->successes;
    }

    /** @return array<int, array{row: int, message: string}> */
    public function getErrors(): array
    {
        return $this->errors;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function isFullSuccess(): bool
    {
        return $this->errors === [] && $this->successes !== [];
    }
}
