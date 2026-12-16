# Disk-space management

- Check free space before resource-intensive work. Prefer lightweight verification,
  existing evidence and safe reusable test resources over repeating expensive tests.
- Obtain explicit owner approval before creating database clones, dumps, full
  backups, duplicate storage trees, large test files or other substantial artifacts.
  First explain the need, estimated size, destination and expected retention period.
- Track temporary files, databases and processes created during each task. Verify
  ownership, isolation and safety before removing your disposable artifacts when
  no longer needed. Do not leave unnecessary test databases, processes or large files.
- Never delete existing backups, unknown temporary files, operational data or
  unrelated files without explicit approval. Inventory earlier artifacts read-only
  and request approval before cleanup.
