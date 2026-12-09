<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Data;

use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Data\Missing;

/**
 * Input for UpdateDashboardAction: a new name, whether it is the default
 * dashboard, whether it is global, or any of them. Fields left out are left
 * as they are.
 *
 * Changing `is_global` either way needs the manage-global ability, which
 * the request checks. Making a dashboard global drops its owner, its shares
 * and its default flag; making it personal gives it to the actor (D-001).
 *
 * `version` is the dashboard version the change was made from, checked and
 * never written as a field. A request must send it; code that vouches for
 * the dashboard's state may leave it out.
 */
final readonly class UpdateDashboardData extends Data
{
    public function __construct(
        public string|Missing $name = new Missing,
        public bool|Missing $isDefault = new Missing,
        public bool|Missing $isGlobal = new Missing,
        public int|Missing $version = new Missing,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'is_default' => ['sometimes', 'boolean'],
            'is_global' => ['sometimes', 'boolean'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}
