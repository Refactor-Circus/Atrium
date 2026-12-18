<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Integrations\Data;

use InvalidArgumentException;
use RefactorCircus\Atrium\Domains\Screens\Data\Screen;
use RefactorCircus\Atrium\Support\Iconify;

/**
 * A global action an integration adds to the shell's top bar, such as
 * "Send feedback": the shell lists the actions of every active integration
 * under `actions`, and the front end shows a button for each one whose
 * component the module registered with `$atrium.shellAction()`, opening it
 * in a slide-over.
 */
final class ShellActionDeclaration
{
    public private(set) string $key;

    public private(set) string $label;

    /** An Iconify name, such as `i-lucide-home`. */
    public private(set) ?string $icon = null;

    /** The component the module registers under; the key unless the manifest names another. */
    public private(set) string $component;

    /**
     * @throws InvalidArgumentException for a key that is not `{package}.{name}`
     */
    public function __construct(string $key, string $label)
    {
        if (preg_match(Screen::KEY_PATTERN, $key) !== 1) {
            throw new InvalidArgumentException("Shell action key [{$key}] must be {package}.{name} and match ".Screen::KEY_PATTERN.'.');
        }

        $this->key = $key;
        $this->label = $label;
        $this->component = $key;
    }

    public static function make(string $key, string $label): self
    {
        return new self($key, $label);
    }

    /**
     * @throws InvalidArgumentException for a value that is not an Iconify name, such as `i-lucide-home`
     */
    public function icon(string $icon): self
    {
        $this->icon = Iconify::assert($icon);

        return $this;
    }

    public function component(string $component): self
    {
        $this->component = $component;

        return $this;
    }
}
