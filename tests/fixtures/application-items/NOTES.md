# Single-resource regression application

This test-owned fixture contains exactly `demo.items`, its dictionary, projection and publication.
It is shared by discovery, publication, generic API and MariaDB isolation/discovery regressions.
Its field names, constraints and directory layout are part of those tests, including their mutation cases.

Do not synchronize it with the runnable demo. Tests that supply an items-only observation provider must
remain independent of new resources or configuration introduced under `demo/application` or
`demo/application-minimal`. Tests copy this fixture into temporary directories before mutations;
MariaDB primary composition reads it directly with a temporary server-side application root override.