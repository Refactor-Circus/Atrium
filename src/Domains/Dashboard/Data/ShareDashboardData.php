<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Data;

use Closure;
use Illuminate\Validation\Rule;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Support\AudienceTypes;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for ShareDashboardAction: who to share a dashboard with, what they
 * may do with it, and the label the sharer typed for them.
 *
 * The audience is an alias from `atrium.audiences.types` and the key of one
 * of its models, as a string (or an integer, for integer keys). The label is
 * never read from the audience (D-003). Sharing again with the same
 * audience replaces the permission and the label (D-014).
 *
 * The rules check the shape; the action checks what needs the database: that
 * the audience exists, that it is not the dashboard's owner, and that the
 * dashboard is not global.
 */
final readonly class ShareDashboardData extends Data
{
    /**
     * The longest label and audience key a share stores.
     */
    public const int MAX_LENGTH = 255;

    public function __construct(
        public string $audienceType,
        public string $audienceId,
        public SharePermission $permission,
        public string $label,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'audience_type' => ['required', 'string', Rule::in(array_keys(app(AudienceTypes::class)->all()))],
            'audience_id' => ['required', self::audienceKey(...)],
            'permission' => ['required', Rule::enum(SharePermission::class)],
            'label' => ['required', 'string', 'max:'.self::MAX_LENGTH],
        ];
    }

    /**
     * A model key: a string up to the max length, or an integer.
     */
    private static function audienceKey(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_int($value) || (is_string($value) && mb_strlen($value) <= self::MAX_LENGTH)) {
            return;
        }

        $fail('The :attribute must be the key of an audience: a string of at most '.self::MAX_LENGTH.' characters, or an integer.');
    }
}
