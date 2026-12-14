## Git Commit Conventions

- We strictly use the **Conventional Commits** standard (e.g., `feat:`, `fix:`, `docs:`, `chore:`, `test:`, `refactor:`).
- Commit messages MUST be concise and explicitly describe the essence of what was accomplished in the task. Avoid vague descriptions; clearly state the changes and additions made.
- **Task Reference**: When committing changes related to a documented task (e.g., from `docs/tasks/`), prefix the description with the task ID followed by ` - `:
  `<type>(<scope>): TASK-1 - concise description` (e.g., `feat(atm-ff): TASK-1 - implement ping timeout handling`).
- **Scopes**:
    - **Library code** (inside `/lib`): Use `lib`.
    - **Tools with sub-utilities, modules, and plugins**: Format as `tool-module` (e.g., `atm-kingstone`, `firefox-controller-http-ping`).
    - **Other tools**: Use the tool's name.
    - **Special scopes**:
        - `agent`: Agent configuration files (like `AGENTS.md` and similar).
        - `IDE`: Files affecting the development environment (e.g., `.vscode/`, `.idea/`).