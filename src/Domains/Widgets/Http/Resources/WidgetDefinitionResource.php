<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Widgets\Http\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * A widget the user may place, as the picker lists it. `component` is the
 * key the client renders it with.
 *
 * @mixin WidgetDefinition
 */
final class WidgetDefinitionResource extends JsonResource
{
    /**
     * A widget definition as `toArray()` sends it.
     *
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        $size = fn (): Type => $schema->object([
            'width' => $schema->integer()->required(),
            'height' => $schema->integer()->required(),
        ])->required();

        return [
            'key' => $schema->string()->required(),
            'label' => $schema->string()->required(),
            'description' => $schema->string()->nullable()->required(),
            'icon' => $schema->string()->nullable()->description('An Iconify name.')->required(),
            'component' => $schema->string()->required(),
            'lazy' => $schema->boolean()->required(),
            'default_size' => $size(),
            'min_size' => $size(),
            'defaults' => $schema->object()->description('Default setting values by key, merged under a placement\'s settings; `{}` when there are none.')->required(),
            'settings' => $schema->array()->items($schema->object([
                'key' => $schema->string()->required(),
                'required' => $schema->boolean()->description('Whether the setting\'s rule contains `required`.')->required(),
            ]))->description('The settings the widget validates; empty when it accepts any.')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'description' => $this->description,
            'icon' => $this->icon,
            'component' => $this->component,
            'lazy' => $this->lazy,
            'default_size' => ['width' => $this->defaultWidth, 'height' => $this->defaultHeight],
            'min_size' => ['width' => $this->minWidth, 'height' => $this->minHeight],
            'defaults' => (object) $this->defaults,
            'settings' => self::settingKeys($this->settings),
        ];
    }

    /**
     * Each setting the rules name, and whether its rule contains `required`.
     * Conditional rules such as `required_if` do not count.
     *
     * @param  array<string, mixed>  $rules
     * @return list<array{key: string, required: bool}>
     */
    private static function settingKeys(array $rules): array
    {
        $keys = [];

        foreach ($rules as $key => $rule) {
            $parts = is_string($rule) ? explode('|', $rule) : (is_array($rule) ? $rule : [$rule]);

            $keys[] = ['key' => (string) $key, 'required' => in_array('required', $parts, true)];
        }

        return $keys;
    }
}
