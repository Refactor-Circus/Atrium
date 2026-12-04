<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for CreateDashboardAction: the dashboard's name, and whether it is
 * global (shown to everyone, with no owner) rather than owned by its
 * creator.
 *
 * Creating a global dashboard needs the manage-global ability; the request
 * checks it before the action runs.
 */
final readonly class CreateDashboardData extends Data
{
    public function __construct(
        public string $name,
        public bool $isGlobal = false,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'is_global' => ['sometimes', 'boolean'],
        ];
    }
}
