## Fact Verification

Before including any factual claim in a plan, specification, or answer — **verify it first using available tools** (`search_web`, `read_url_content`, `run_command`, etc.). Do not rely on training-time knowledge for facts that can go stale or that you are not certain about.

**What must always be verified:**

- **External packages and libraries**: confirm existence and correct name on the registry.
- **API surfaces and method signatures**: confirm the actual public API of a library by reading its source or documentation, not by guessing from the name or description.