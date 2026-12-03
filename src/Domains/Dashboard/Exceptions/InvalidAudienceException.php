<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Exceptions;

use RefactorCircus\Atrium\Contracts\ResolvesAudiences;
use RefactorCircus\Atrium\Exceptions\AtriumException;

/**
 * The `atrium.audiences` config cannot be used: an alias whose model cannot
 * be found, or a resolver that is not one. Thrown where shares are first
 * used, with the key to fix. It is a bug of the host's config, so it is a
 * 500.
 */
final class InvalidAudienceException extends AtriumException
{
    protected int $status = 500;

    public static function providerNotEloquent(string $alias, string $guard, string $provider): self
    {
        return new self(sprintf(
            'Atrium cannot resolve the [%s] share audience: the [%s] provider of the default guard [%s] is not Eloquent. Set [atrium.audiences.types.%s] to your user model class.',
            $alias,
            $provider,
            $guard,
            $alias,
        ));
    }

    public static function providerWithoutModel(string $alias, string $guard, string $provider): self
    {
        return new self(sprintf(
            'Atrium cannot resolve the [%s] share audience: the [%s] provider of the default guard [%s] has no model. Set [atrium.audiences.types.%s] to your user model class.',
            $alias,
            $provider,
            $guard,
            $alias,
        ));
    }

    public static function notAModel(string $alias, string $class): self
    {
        return new self(sprintf(
            'Atrium share audience [%s] maps to [%s], which is not an Eloquent model. Fix [atrium.audiences.types.%s].',
            $alias,
            $class,
            $alias,
        ));
    }

    public static function notAResolver(string $class): self
    {
        return new self(sprintf(
            '[atrium.audiences.resolver] names [%s], which does not implement [%s].',
            $class,
            ResolvesAudiences::class,
        ));
    }
}
