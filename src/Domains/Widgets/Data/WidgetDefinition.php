<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Widgets\Data;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RefactorCircus\Atrium\Support\Iconify;

/**
 * A widget type a plugin makes available.
 *
 * Registering a definition only offers the widget in the picker. It never
 * places the widget on a dashboard; that is always a user action.
 *
 * Every property is publicly readable but only writable from inside the class,
 * so a definition is configured through its fluent setters and cannot be
 * mutated from the outside once built.
 */
class WidgetDefinition
{
    public private(set) string $label;

    public private(set) ?string $description = null;

    /** An Iconify name, such as `i-lucide-home`. */
    public private(set) ?string $icon = null;

    /**
     * The key the client renders the widget with: the component registered
     * for it in the front end's `defineAtriumModule({ widgets }) ()`. The definition key by default.
     */
    public private(set) string $component;

    public private(set) int $defaultWidth = 4;

    public private(set) int $defaultHeight = 2;

    public private(set) int $minWidth = 1;

    public private(set) int $minHeight = 1;

    public private(set) bool $lazy = false;

    /**
     * Laravel validation rules for a placement's settings, keyed by setting.
     * Empty accepts any settings.
     *
     * @var array<string, mixed>
     */
    public private(set) array $settings = [];

    /**
     * Default setting values, merged under a placement's stored settings on
     * read only: they are never stored, so a later change reaches every
     * existing placement.
     *
     * @var array<string, mixed>
     */
    public private(set) array $defaults = [];

    /** @var (Closure(array<string, mixed>): array<string, mixed>)|null */
    private ?Closure $resolver = null;

    /** @var (Closure(Request): bool)|null */
    private ?Closure $authorize = null;

    final public function __construct(public readonly string $key)
    {
        $this->label = $key;
        $this->component = $key;
    }

    public static function make(string $key): static
    {
        return new static($key);
    }

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function description(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * @throws InvalidArgumentException for a value that is not an Iconify name, such as `i-lucide-home`
     */
    public function icon(string $icon): static
    {
        $this->icon = Iconify::assert($icon);

        return $this;
    }

    /**
     * Render the widget with the client component registered under this key,
     * instead of the definition key.
     */
    public function component(string $component): static
    {
        $this->component = $component;

        return $this;
    }

    public function defaultSize(int $width, int $height): static
    {
        $this->defaultWidth = $width;
        $this->defaultHeight = $height;

        return $this;
    }

    public function minSize(int $width, int $height): static
    {
        $this->minWidth = $width;
        $this->minHeight = $height;

        return $this;
    }

    /**
     * Send the widget without its data and let the client fetch the data
     * afterwards, so a slow widget does not hold up the dashboard.
     */
    public function lazy(bool $lazy = true): static
    {
        $this->lazy = $lazy;

        return $this;
    }

    /**
     * Validate each placement's settings, merged over the defaults, with these
     * Laravel rules, on every layout save.
     *
     * @param  array<string, mixed>  $rules  rules keyed by setting, as a string or a list
     */
    public function settings(array $rules): static
    {
        $this->settings = $rules;

        return $this;
    }

    /**
     * Values a placement's settings fall back to when they leave a key out.
     *
     * @param  array<string, mixed>  $defaults
     */
    public function defaults(array $defaults): static
    {
        $this->defaults = $defaults;

        return $this;
    }

    /**
     * Resolve the data sent to the widget's component. The resolver gets the
     * placement's settings merged over the defaults.
     *
     * @param  Closure(array<string, mixed>): array<string, mixed>  $resolver
     */
    public function resolve(Closure $resolver): static
    {
        $this->resolver = $resolver;

        return $this;
    }

    /**
     * @param  Closure(Request): bool  $callback
     */
    public function authorize(Closure $callback): static
    {
        $this->authorize = $callback;

        return $this;
    }

    /**
     * A placement's settings as the widget reads them: the stored settings
     * merged over the defaults.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public function settingsFor(array $stored): array
    {
        return array_replace($this->defaults, $stored);
    }

    /**
     * Check a placement's stored settings, merged over the defaults, against
     * the rules. Without rules any settings pass.
     *
     * @param  array<string, mixed>  $stored
     * @param  string  $attribute  the input field the settings came from; errors are keyed `{attribute}.{key}`
     *
     * @throws ValidationException when a setting fails its rule
     */
    public function validateSettings(array $stored, string $attribute = 'settings'): void
    {
        if ($this->settings === []) {
            return;
        }

        $validator = Validator::make($this->settingsFor($stored), $this->settings);

        if (! $validator->fails()) {
            return;
        }

        $errors = [];

        foreach ($validator->errors()->messages() as $key => $messages) {
            $errors[$attribute.'.'.$key] = $messages;
        }

        throw ValidationException::withMessages($errors);
    }

    /**
     * @param  array<string, mixed>  $settings  the stored settings; the defaults are merged under them
     * @return array<string, mixed>
     */
    public function resolveData(array $settings = []): array
    {
        return $this->resolver === null ? [] : ($this->resolver)($this->settingsFor($settings));
    }

    public function isAuthorized(Request $request): bool
    {
        return $this->authorize === null || ($this->authorize)($request) === true;
    }
}
