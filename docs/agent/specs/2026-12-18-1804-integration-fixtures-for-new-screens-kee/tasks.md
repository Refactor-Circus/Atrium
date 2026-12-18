# Tasks: Integration fixtures for new screens, Keen 4

## Group 1: Keen 4 opt-in, stray requests, local install
depends on: none
files: composer.json, bin/composer-local.php, config/atrium.php, src/AtriumServiceProvider.php, src/Domains/Mcp/AtriumServer.php, tests/TestCase.php, tests/ArchTest.php, tests/Feature/KeenHistoryOptInTest.php, tests/Feature/HistoryPermissionTest.php, tests/Feature/Mcp/ParityTest.php, tests/Feature/Api/RoutesApiTest.php, tests/Feature/Integrations/NoPackageCodeTest.php, tests/Feature/DocsTest.php, tests/Feature/ConfigTest.php, README.md, UPGRADE.md, CHANGELOG.md, resources/boost/skills/atrium-development/SKILL.md
criteria: 8, 9, 10, 11, 12, 13

- [x] 1.1 Write tests for the flags, the route and the tool on and off
- [x] 1.2 Implement the config, provider route, server tool, composer constraint, stray-request guard and composer-local `@dev`
- [x] 1.3 Docs
- [x] 1.4 Run composer test:unit; all green

## Group 2: Guardian, Callsheet and Heckler fixtures
depends on: 1
files: tests/Fixtures/Manifests/{guardian,callsheet,heckler}/integration.json, tests/Feature/Integrations/{Guardian,Callsheet,Heckler}IntegrationTest.php, tests/Feature/Integrations/ManifestTest.php, ui/sdk/test/fixtures/integrations/{guardian,callsheet,heckler}.json, tests/Fixtures/Integrations/suite-screens.json
criteria: 1, 2, 3, 4

- [x] 2.1 Write the integration tests
- [x] 2.2 Copy the manifests and regenerate the fixtures with UPDATE_FIXTURES=1
- [x] 2.3 Run composer test:unit; all green

## Group 3: Shell actions
depends on: 2
files: ui/sdk/schema/integration.schema.json, ui/sdk/vite/manifest.mjs, ui/sdk/test/fixtures/manifests/cases.json, src/Domains/Integrations/Data/ShellActionDeclaration.php, src/Domains/Integrations/Data/RegisteredIntegration.php, src/Domains/Integrations/Services/IntegrationManifests.php, src/Domains/Integrations/Services/IntegrationRegistry.php, src/Domains/Navigation/Http/Resources/ShellResource.php, tests/Feature/Integrations/ShellActionsTest.php, ui/sdk/test/fixtures/shell*.json, openapi.json, ui/sdk/src/client/schema.d.ts, ui/sdk/src/types/atrium.ts, ui/sdk/src/registry.ts, ui/sdk/src/runtime/module.ts, ui/sdk/src/components/AtriumShellActions.vue, ui/sdk/src/components/AtriumTopbar.vue, ui/sdk/locales, ui/sdk/test/shell-actions.test.ts, MODULES.md, dist/
criteria: 5, 6, 7

- [ ] 3.1 Write PHP and Vitest tests for the manifest rules, the shell payload and the top bar
- [ ] 3.2 Implement schema, PHP, payload, SDK and top bar; regenerate fixtures, OpenAPI, client and dist
- [ ] 3.3 Run composer test:unit and composer test:ui; all green
