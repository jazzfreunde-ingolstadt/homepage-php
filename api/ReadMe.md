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

### Run Unit Tests

To ensure the integrity of the backend, all important backend functionality is covered by unit tests \([see: PHPUnit](https://phpunit.de/index.html)\).

The VS Code task `Run Unit Tests` or `bin/phpunit` runs the PHPUnit tests using an in-memory database. Rendering tests need the generated app and mail entrypoints; build them after installing dependencies.

### OAuth server

The API provides an authorization-code server for the pre-registered first-party webapp. Requests must include an explicit `scope` and an S256 PKCE challenge. `authenticated` uses the existing email verification-code login; `registered` requires the existing login-link login. Only the configured first-party client is approved automatically. OAuth is not OpenID Connect.

Existing API operations remain public. `GET /api/me` requires a bearer token and returns its `subject` (the email address) and `scopes`. The JWT is signed, not encrypted, so its subject is visible to anyone holding it. The authorization-server metadata is at `/.well-known/oauth-authorization-server` and the protected-resource metadata is at `/.well-known/oauth-protected-resource/api/me`.

For example, after obtaining an access token, check it with `curl -H "Authorization: Bearer $ACCESS_TOKEN" https://localhost/api/me`. The OAuth routes are not yet included in the generated API Platform specification or TypeScript types.

Access tokens last one hour. Refresh tokens last one month and rotate on use. Logging out of the website does not revoke already issued OAuth tokens. Restrict future registered-user operations using both the `registered` scope and the user's required role; a verification-code token never inherits registered-user roles. Symfony stores the granted scopes in the authentication token's `oauth2_scope` attribute.

For local use, configure `OAUTH_ISSUER` to the actual HTTPS origin and set `OAUTH_ENCRYPTION_KEY` and `OAUTH_PASSPHRASE` to independent random secrets in the ignored `.env.local` file. For each secret, generate a separate hex value with `openssl rand -hex 32`. Generate a distinct signing key pair with restrictive file permissions:

```bash
umask 077
bin/console league:oauth2-server:generate-keypair --skip-if-exists
```

The default key paths are under ignored `config/jwt/`. Keep private keys and secrets out of Git. Do not reuse them between local, staging and production environments.

After preparing the database and applying the OAuth migration, register the webapp with its actual, exact callback URL:

```bash
bin/console league:oauth2-server:create-client --public \
  --redirect-uri='https://webapp.example/callback' \
  --grant-type=authorization_code --grant-type=refresh_token \
  --scope=authenticated --scope=registered Webapp webapp
```

Replace the example callback before running the command. Redirect URIs match exactly except for loopback HTTP ports, which may vary as permitted by OAuth for native applications. The client ID must match `OAUTH_FIRST_PARTY_CLIENT_ID`, and the client must remain public with plain PKCE disabled. Register only trusted first-party clients. Access and refresh tokens and authorization codes can be removed after expiry with `bin/console league:oauth2-server:clear-expired-tokens`.

For IONOS, provision the key files outside the deployed application and configure separate `OAUTH_STAGING_*` and `OAUTH_PRODUCTION_*` deployment secrets for `PRIVATE_KEY_PATH`, `PUBLIC_KEY_PATH`, `PASSPHRASE`, and `ENCRYPTION_KEY`. Set the secrets and key permissions before deploying; apply the migration and register the client using the deployment's own database. Ask before changing the shared development database.

Unit tests cover OAuth authorization decisions, token identity selection, and identifier mapping. The HTTP tests cover the endpoint contracts, while the login journey tests verify that both existing email-login flows resume OAuth with the correct privileges. Run them without shared services:

```bash
./vendor/bin/phpunit --filter 'OAuth|AccessTokenHandlerTest|AuthenticationEntryPointTest'
```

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
