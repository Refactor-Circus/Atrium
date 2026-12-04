<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Atrium\Domains\Dashboard\Exceptions\InvalidAudienceException;

/**
 * The share audiences `atrium.audiences.types` declares: each alias a share
 * may name, and the model class behind it.
 *
 * A null class is the model of the default guard's auth provider, so the
 * default `['user' => null]` follows the host's user model. It is read on
 * use, never at boot, so a host whose provider is not Eloquent learns which
 * key to set where shares are first used.
 */
final readonly class AudienceTypes
{
    public function __construct(private Repository $config) {}

    /**
     * Every alias with its model class.
     *
     * @return array<string, class-string<Model>>
     *
     * @throws InvalidAudienceException for an alias whose model cannot be found
     */
    public function all(): array
    {
        /** @var array<string, string|null> $types */
        $types = (array) $this->config->get('atrium.audiences.types', []);
        $resolved = [];

        foreach ($types as $alias => $class) {
            $class ??= $this->providerModel($alias);

            if (! is_a($class, Model::class, true)) {
                throw InvalidAudienceException::notAModel($alias, $class);
            }

            $resolved[$alias] = $class;
        }

        return $resolved;
    }

    /**
     * Whether a share may name the alias.
     */
    public function has(string $alias): bool
    {
        return array_key_exists($alias, (array) $this->config->get('atrium.audiences.types', []));
    }

    /**
     * The model class behind an alias, or null for an alias not declared.
     *
     * @return class-string<Model>|null
     */
    public function classFor(string $alias): ?string
    {
        return $this->all()[$alias] ?? null;
    }

    /**
     * The alias a model is an audience under: the first whose class it is,
     * or extends. Null when it is no audience.
     */
    public function aliasFor(Model $model): ?string
    {
        foreach ($this->all() as $alias => $class) {
            if ($model instanceof $class) {
                return $alias;
            }
        }

        return null;
    }

    /**
     * The model of the default guard's provider.
     *
     * @throws InvalidAudienceException when that provider is not Eloquent or has no model
     */
    private function providerModel(string $alias): string
    {
        $guard = (string) $this->config->get('auth.defaults.guard', 'web');
        $provider = (string) $this->config->get("auth.guards.{$guard}.provider", 'users');
        $settings = (array) $this->config->get("auth.providers.{$provider}", []);

        if (($settings['driver'] ?? null) !== 'eloquent') {
            throw InvalidAudienceException::providerNotEloquent($alias, $guard, $provider);
        }

        $model = $settings['model'] ?? null;

        if (! is_string($model) || $model === '') {
            throw InvalidAudienceException::providerWithoutModel($alias, $guard, $provider);
        }

        return $model;
    }
}
