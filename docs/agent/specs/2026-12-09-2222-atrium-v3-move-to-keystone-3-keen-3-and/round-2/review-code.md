VERDICT: PASS

Round 2: the round-1 failure is fixed. tests/TestCase.php now points ModuleDiscovery at tests/Fixtures/Vendor, an empty Composer install, so Keen no longer registers in every test. composer test passes: phpstan 0 errors, pint clean, pest 2011 passed and 1 skipped. Keen coverage remains in KeenIntegrationTest and the manifest fixtures. No findings.
