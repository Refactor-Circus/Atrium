<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Support\Authorization;

use RefactorCircus\Keystone\Authorization\Abilities;

/**
 * The abilities Atrium checks, declared in Keystone's `Abilities` registry
 * from `AtriumServiceProvider::boot()`, so a role store (Guardian) can list,
 * seed and grant them (D-019).
 *
 * They are the defaults of `atrium.gate` and
 * `atrium.abilities.manage_global_dashboards`. Personal dashboards need no
 * ability of their own beyond `atrium.view`: ownership and shares decide
 * them. Settings panels, widgets, nav items and screen extensions are
 * authorized by the package that declares them, so Atrium adds none.
 *
 * `atrium.audit.view` guards Atrium's whole history, which Keen serves
 * (v3 D-002); `AtriumHistory` is the rule Keen asks.
 *
 * `grantTo` names the default roles a role store may seed with each ability:
 * `admin` and `member` both open Atrium; nobody is seeded with managing
 * global dashboards, which changes what every user sees, so an install
 * grants it on purpose (a super-admin always has it); `admin` reads the
 * history.
 */
final class AtriumAbilities
{
    /**
     * Open Atrium: its page, its API and its MCP server.
     */
    public const string VIEW = 'atrium.view';

    /**
     * Create, change, lay out, share and delete global dashboards.
     */
    public const string MANAGE_GLOBAL_DASHBOARDS = 'atrium.dashboards.manage-global';

    /**
     * Read Atrium's whole history, which Keen serves (`GET {prefix}/history`,
     * `list-atrium-history-tool`). One dashboard's history needs its `view`
     * policy instead (`AtriumHistory`).
     */
    public const string AUDIT_VIEW = 'atrium.audit.view';

    /**
     * The Gate names Atrium used before D-019 (`viewAtrium`, and
     * `manageAtriumGlobalDashboards` earlier in the v2.1 work), still
     * honoured while an app defines them.
     *
     * @var array<string, string>
     */
    public const array LEGACY_GATES = [
        self::VIEW => 'viewAtrium',
        self::MANAGE_GLOBAL_DASHBOARDS => 'manageAtriumGlobalDashboards',
    ];

    /**
     * Every ability Atrium declares, with its description.
     *
     * @var array<string, string>
     */
    public const array ABILITIES = [
        self::VIEW => 'Open Atrium: its page, API and MCP server, with dashboards of their own and those shared with them.',
        self::MANAGE_GLOBAL_DASHBOARDS => 'Create, edit, lay out, share and delete global dashboards, and turn a dashboard global or back.',
        self::AUDIT_VIEW => 'Read the history of every change made in Atrium, as Keen records it.',
    ];

    /**
     * The default roles each ability is granted to.
     *
     * @var array<string, list<string>>
     */
    private const array GRANT_TO = [
        self::VIEW => ['admin', 'member'],
        self::MANAGE_GLOBAL_DASHBOARDS => [],
        self::AUDIT_VIEW => ['admin'],
    ];

    /**
     * Define every Atrium ability in the registry, once: booting the
     * provider again leaves them as they are.
     */
    public static function define(Abilities $abilities): void
    {
        foreach (self::ABILITIES as $ability => $description) {
            if ($abilities->has($ability)) {
                continue;
            }

            $abilities->define($ability, $description, self::grantTo($ability));
        }
    }

    /**
     * The default roles an ability is granted to.
     *
     * @return list<string>
     */
    public static function grantTo(string $ability): array
    {
        return self::GRANT_TO[$ability] ?? [];
    }
}
