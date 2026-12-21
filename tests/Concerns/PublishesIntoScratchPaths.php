<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Tests\Concerns;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\ParallelTesting;

/**
 * Points the host's config and app paths at a scratch directory of this
 * test's own, before the service providers register what they publish, so
 * a test that publishes config or generates a class never writes into
 * Testbench's skeleton, which every parallel worker reads its config from.
 * TestCase::defineEnvironment() calls usePublishScratchPaths() for a test
 * that uses this trait; the directory is removed with the application.
 */
trait PublishesIntoScratchPaths
{
    protected function usePublishScratchPaths(Application $app): void
    {
        $scratch = sys_get_temp_dir().'/atrium-publish-'.(ParallelTesting::token() ?: 'serial').'-'.getmypid().'-'.bin2hex(random_bytes(4));

        // The namespace is read off the skeleton's composer.json, which
        // maps App\ to its own app/, so it is settled before app/ moves.
        $app->getNamespace();

        $app->useConfigPath($scratch.'/config');
        $app->useAppPath($scratch.'/app');

        $this->beforeApplicationDestroyed(fn (): bool => (new Filesystem)->deleteDirectory($scratch));
    }
}
