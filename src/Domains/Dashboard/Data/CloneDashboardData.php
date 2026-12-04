<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for CloneDashboardAction: the copy's name. Left out, the copy is
 * named `"{name} (copy)"`, cut to NAME_MAX_LENGTH, the same limit the rule
 * puts on a given name.
 */
final readonly class CloneDashboardData extends Data
{
    /**
     * The longest name a copy may have, given or made up.
     */
    public const int NAME_MAX_LENGTH = 255;

    public function __construct(
        public ?string $name = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['sometimes', 'nullable', 'string', 'max:'.self::NAME_MAX_LENGTH],
        ];
    }
}
