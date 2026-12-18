# Homepage der Jazzfreunde Ingolstadt e.V.

[![Code Health](https://github.com/jazzfreunde-ingolstadt/homepage-php/actions/workflows/lint-sourcecode.yml/badge.svg)](https://github.com/jazzfreunde-ingolstadt/homepage-php/actions/workflows/lint-sourcecode.yml) [![Unit Tests](https://github.com/jazzfreunde-ingolstadt/homepage-php/actions/workflows/run-unittests.yml/badge.svg)](https://github.com/jazzfreunde-ingolstadt/homepage-php/actions/workflows/run-unittests.yml) [![Deploy Now: Deploy to IONOS](https://github.com/jazzfreunde-ingolstadt/homepage-php/actions/workflows/deploy-to-ionos.yaml/badge.svg)](https://github.com/jazzfreunde-ingolstadt/homepage-php/actions/workflows/deploy-to-ionos.yaml) [![Deploy Now: Orchestration](https://github.com/jazzfreunde-ingolstadt/homepage-php/actions/workflows/homepage-php-orchestration.yaml/badge.svg)](https://github.com/jazzfreunde-ingolstadt/homepage-php/actions/workflows/homepage-php-orchestration.yaml)

Offizielle Website der Jazzfreunde Ingolstadt.

## Isolated development environments

Each Git worktree can run its own VS Code dev container with the complete repository. Docker Desktop with WSL 2 integration, Git, VS Code, and the Dev Containers extension are required. Install the [Dev Containers CLI](https://github.com/devcontainers/cli) in WSL:

```bash
curl -fsSL https://raw.githubusercontent.com/devcontainers/cli/main/scripts/install.sh | sh
export PATH="$HOME/.devcontainers/bin:$PATH"
```

In a WSL terminal, from the main checkout, create a worktree and start its container:

```bash
git worktree add ../my-agent-worktree -b my-agent-branch
../my-agent-worktree/.devcontainer/up.sh
```

The script obtains the Git common directory from that worktree and passes it to the CLI; remaining settings come from `.devcontainer/devcontainer.json`.
Use **Dev Containers: Attach to Running Container** in VS Code to attach to the container created by the CLI, then open `default.code-workspace` from the worktree using **File: Open Workspace from File**.

The container uses a [custom seccomp profile](.devcontainer/seccomp.md) to allow nested Codex sandboxes. It relaxes some Docker syscall restrictions and must be reviewed when Docker's default profile changes.

Repeat with a different worktree and branch for each agent.
The repository and dependencies are separate per worktree, but Git operations still share repository metadata.

For API dependencies, tests, Apache, debugging and shared services, see the [API development guide](api/ReadMe.md).

For webapp dependencies and development, see the [webapp development guide](webapp/README.md).

The image includes PHP extensions, Composer, Node and the combined VS Code extensions. VS Code and Apache workers use the same `developer` user, with its UID adjusted to the local user; the user has passwordless sudo inside the container. Dependencies and caches live in the worktree and persist until manually removed, including after stopping its container.
