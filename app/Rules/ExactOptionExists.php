<?php

namespace App\Rules;

use App\Models\Option;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * MySQL compares option IDs case-insensitively (e.g. CREATIVE:7 matches creative:7),
 * so verify the stored option ID matches the submitted string byte-for-byte.
 */
class ExactOptionExists implements ValidationRule
{
    public function __construct(
        private readonly string $optionKey,
        private readonly string $message,
        private readonly bool $onlyActive = false,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $exists = Option::query()
            ->where('id', $value)
            ->where('key', $this->optionKey)
            ->when($this->onlyActive, fn ($query) => $query->where('archived', false))
            ->value('id') === $value;

        if (! $exists) {
            $fail($this->message);
        }
    }
}
