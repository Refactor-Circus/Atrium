# Standards for Atrium v3: move to Keystone 3, Keen 3 and Cortex 3

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | Keystone `^3.0` the only suite requirement; Keen/Cortex stay out |
| architecture/service-providers | vendor/refactor-circus/standards/standards/architecture/service-providers.md | refactor-circus/standards@dev-main | `loadApiRoutesFrom()` override in Atrium's base provider |
| architecture/configuration | vendor/refactor-circus/standards/standards/architecture/configuration.md | refactor-circus/standards@dev-main | `audit` section and banner kept and updated; no new keys |
| architecture/public-api | vendor/refactor-circus/standards/standards/architecture/public-api.md | refactor-circus/standards@dev-main | Major release; CHANGELOG and UPGRADE for changed behaviour |
| atrium/domains | docs/agent/standards/atrium/domains.md | local | Routes load through Keystone's group with JSON forced ahead |
| atrium/integrations | docs/agent/standards/atrium/integrations.md | local | Keen's history UI stays Keen's manifest-driven module |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | History test keeps its behaviour assertions without removed classes |
| testing/arch-tests | vendor/refactor-circus/standards/standards/testing/arch-tests.md | refactor-circus/standards@dev-main | Keystone-only dependency rule stays enforced |
| http/authorization | vendor/refactor-circus/standards/standards/http/authorization.md | refactor-circus/standards@dev-main | Atrium's history rule asks the record's policy and the `atrium.audit.view` ability (D-002) |
