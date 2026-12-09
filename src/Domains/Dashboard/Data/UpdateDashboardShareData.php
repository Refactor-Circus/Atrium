<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Data;

use Illuminate\Validation\Rule;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Data\Missing;

/**
 * Input for UpdateDashboardShareAction: a share's new permission, its new
 * label, or both. Fields left out are left as they are. The audience of a
 * share never changes: share with another audience instead.
 */
final readonly class UpdateDashboardShareData extends Data
{
    public function __construct(
        public SharePermission|Missing $permission = new Missing,
        public string|Missing $label = new Missing,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'permission' => ['sometimes', 'required', Rule::enum(SharePermission::class)],
            'label' => ['sometimes', 'required', 'string', 'max:'.ShareDashboardData::MAX_LENGTH],
        ];
    }
}
