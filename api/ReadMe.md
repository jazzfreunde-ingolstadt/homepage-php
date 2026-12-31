# About this project

## Getting Started

> [!IMPORTANT]
> If some PHP scripts cannot be executed due to missing permissions, reapply executable permissions to all executables in the `bin` directory.
>
> `root:/usr/project# chmod -R +x api/bin`

### Install PHP Dependencies

The VS Code task `composer install` is available to install the Composer dependencies.

In the `api` dev-container terminal, install the PHP and npm dependencies and build the app and mail assets:

```bash
composer install
npm ci
npm run app:build:dev
npm run mail:build:dev
```

### Set Up the Database (Optional)

Only a live environment needs the shared database, whose data is shared across worktrees. Start and connect the [optional shared services](#optional-shared-services) first. If a new database needs initial data, the process consists of a base script followed by database migrations.

1. Import the base script:
  Run the latest SQL export `.docker/database/export_*.sql`.
  You can use the [phpMyAdmin](http://localhost:81) web interface, which is available as a local container.

2. Run the migrations:
  The VS Code task `Migrate database` is available to run the database migrations.

[siehe: Symfony - DoctrineMigrationsBundle](https://symfony.com/bundles/DoctrineMigrationsBundle/current/index.html)

### Set up OAuth for local development

From the API directory, run this once on a fresh checkout to generate local credentials:

```bash
(
  set -eu
  umask 077
  mkdir -p config/jwt
  for file in config/jwt/private.pem config/jwt/public.pem .env.dev.local; do
    if [ -e "$file" ] || [ -L "$file" ]; then
      printf 'Not overwriting %s; keep the existing settings and configure only the missing credentials.\n' "$file" >&2
      exit 1
    fi
  done
  openssl genpkey -quiet -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out config/jwt/private.pem
  openssl pkey -in config/jwt/private.pem -pubout -out config/jwt/public.pem
  encryption_key=$(openssl rand -hex 32)
  printf 'OAUTH_ENCRYPTION_KEY=%s\n' "$encryption_key" > .env.dev.local
)
```

### Deploy OAuth signing keys

For each Deploy Now deployment, add these GitHub Actions repository secrets:

- `IONOS_DEPLOYMENT_<ID>_OAUTH_PRIVATE_KEY`
- `IONOS_DEPLOYMENT_<ID>_OAUTH_PUBLIC_KEY`
- `IONOS_DEPLOYMENT_<ID>_OAUTH_PASSPHRASE` (only for an encrypted private key)

Use the same `IONOS_DEPLOYMENT_<ID>` prefix as the existing SSH username secret. The deployment ID is uppercase with underscores in place of hyphens. Use the full multiline RSA PEM contents, not file paths or base64. The signing key action and the deployed application use the same deployment-specific passphrase.

 Also set the GitHub Actions repository secrets `OAUTH_STAGING_ENCRYPTION_KEY` and `OAUTH_PRODUCTION_ENCRYPTION_KEY`. Generate a separate value for each environment with `openssl rand -hex 32` and keep each value stable across deployments.

Build a new artifact before deploying this change. The [signing key action](../.github/actions/write-oauth-signing-keys/action.yaml) writes the key pair to `config/jwt` immediately before upload to IONOS. Apache denies direct HTTP access to the entire `config` directory. The keys are not included in the stored build artifact. Keep them out of Git.

### Provision the OAuth client

Recurring Deploy Now deployments provision the client after migrations and before leaving maintenance mode. Set the GitHub Actions repository secret `OAUTH_STAGING_REDIRECT_URI` for staging and `OAUTH_PRODUCTION_REDIRECT_URI` for production to the exact HTTPS callback for each environment.

If the callback URL contains an apostrophe, use `%27` instead in both the secret and the webapp's redirect URI. The two URLs must match exactly.

For local setup or initial deployment, run migrations and then run this from the API directory with the environment's exact callback URL:

```bash
bin/console app:oauth:provision-client 'https://webapp.example.org/oauth/callback'
```

### Run Unit Tests

To ensure the integrity of the backend, all important backend functionality is covered by unit tests \([see: PHPUnit](https://phpunit.de/index.html)\).

The VS Code task `Run Unit Tests` or `bin/phpunit` runs the PHPUnit tests using an in-memory database. Rendering tests need the generated app and mail entrypoints; build them after installing dependencies.

### Build Frontend

The frontend uses Symfony's [Twig](https://twig.symfony.com/) by default.
[Webpack Encore](https://symfony.com/doc/current/frontend/encore/index.html) is used for client-side logic, allowing JavaScript-based components to be embedded in templates.
Together with [Symfony UX](https://ux.symfony.com/) and [Symfony UX React](https://symfony.com/bundles/ux-react/current/index.html), this enables React components to be integrated as micro frontends.

To compile the Encore components, run the VS Code task `build encore`.

## Development Workflow

### PHP Namespaces

Application code uses `Jazzfreunde\Api`, mapped to `src/` by Composer.
API Platform resources use `Jazzfreunde\Api\Platform` and live in `src/Platform/`.

When deploying the namespace rename:

- Enable maintenance mode and stop scheduled message producers, then drain Messenger queues with the old release before switching. Resolve failed messages as well; serialized messages reference the old classes.
- Stop old workers, deploy the new code, run `composer install` and `bin/console doctrine:migrations:migrate`, then clear/warm the Symfony cache and restart workers.
- The data migration updates entity class names in existing confirmation metadata. Existing sessions containing serialized users must be invalidated; users will need to sign in again.

### Symfony Console

Many development tools are run through the Symfony Console component.
See the [Symfony Console documentation](https://symfony.com/doc/current/console.html).
Some of the most important Symfony Console commands are:

Messenger [(Documentation)](https://symfony.com/doc/current/messenger.html#consuming-messages-running-the-worker)
  Consume messages, for example, to send emails.
  ```bash
    bin/console messenger:consume async --time-limit=15
  ```
Doctrine Migrations [(Documentation)](https://symfony.com/doc/current/bundles/DoctrineMigrationsBundle/index.html)
  Run migrations.
  ```bash
      bin/console doctrine:migrations:migrate
      bin/console doctrine:migrations:diff
  ```

### Local Development Server

Start Apache using `start-apache` in the dev container and stop it with `stop-apache`. Use VS Code's **Ports** view for the forwarded HTTP port 80 or HTTPS port 443; each window can use a different local port. The HTTPS certificate is self-signed and requires browser approval.
If the frontend has not yet been compiled, compile it before opening the site. This also applies to the email templates.
Use the `npm run app:server` script to develop the interface.

CLI PHP uses the development ini and Xdebug coverage mode. Apache uses the same PHP settings with Xdebug debug mode and connects to VS Code at `127.0.0.1:9003` inside the container. Start the API's **Listen for Xdebug** configuration and trigger Xdebug in the browser to debug a request.

### Optional Shared Services

The live database and mail server are optional and shared across worktrees. From a WSL terminal in the `api` directory, start them without deleting volumes:

```bash
docker compose -f .docker/docker-compose.yml up -d
docker network ls --filter label=com.docker.compose.project=jazzfreunde-dev-environment
docker ps --format 'table {{.ID}}\t{{.Names}}\t{{.Image}}'
```

Identify the Compose network (normally `jazzfreunde-dev-environment_default`) and the intended dev container ID from `docker ps`, then attach it manually:

```bash
docker network connect jazzfreunde-dev-environment_default <container-id>
```

Inside the dev container, `getent hosts jazzfreunde-mysql-database jazzfreunde-mail-server` checks DNS; the following checks TCP connections:

```bash
php -r 'foreach (["jazzfreunde-mysql-database:3306", "jazzfreunde-mail-server:587"] as $address) { $s = @stream_socket_client("tcp://$address", $errno, $error, 3); echo "$address: ", $s ? "reachable\n" : "$error\n"; if ($s) fclose($s); }'
```

phpMyAdmin is available at `http://localhost:81` and MailDev at `http://localhost:82` on the host. The database, mail and their contents are shared, not isolated between containers.

Disconnect before removing or recreating the Compose network, and reconnect afterwards if needed:

```bash
docker network disconnect jazzfreunde-dev-environment_default <container-id>
```

Do not use `docker compose down -v` or delete the shared database volume; the Compose project and volume retain their existing identity.

### Static Code Analysis

The project uses [PHPStan](https://phpstan.org/) at maximum strictness, with Symfony, Doctrine, and PHPUnit extensions.
PHP 8.4 property hooks are supported, including type checking inside getters and setters.
Application code, libraries, and tests are analysed. There is no baseline for existing findings.

Run the VS Code task `Static Code Analysis` (which warms the development container first), or:

```sh
APP_ENV=dev bin/console cache:warmup
bin/phpstan analyse
```

For focused analysis, pass files or directories after `analyse`, for example `bin/phpstan analyse src/Service`.
Warm the container again after changing service configuration. Analysis uses Doctrine metadata without connecting to the database.

### Twig Template Linting

Run the VS Code task `Lint Twig templates` or:

```bash
bin/console lint:twig --excludes=zurb_2
```

This validates the project and dependency templates except Symfony's unused Zurb email templates, which require the optional `twig/inky-extra` package. Inky is disabled in this project and does not need to be installed.

### Local Email Server

When the optional shared services are running and connected, outgoing email is intercepted by MailDev at http://localhost:82.

## API Documentation

API Operations are handled through the [API Platfrom](https://api-platform.com/).

### Swagger UI

You can access the Swagger UI for the API at the following URL:

```
http://localhost/api/index.html
```
