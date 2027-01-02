<?php

declare(strict_types=1);

namespace App\Service\Setup;

use App\Service\EnvironmentWriter;

/**
 * Setup wizard step 2: which values the database form is pre-filled with.
 *
 * Priority (first hit wins): form data kept in the session from a previous submit,
 * the resolved DATABASE_URL (Symfony's .env cascade), .env.local, the Docker standalone
 * defaults. Read-only: writes neither session, files nor flashes — the controller shows
 * the notice, if any.
 */
final class SetupDatabaseDefaultsResolver
{
    public const DOCKER_SOCKET = '/run/mysqld/mysqld.sock';

    public function __construct(
        private readonly EnvironmentWriter $environmentWriter,
        private readonly DatabaseProvisioner $databaseProvisioner,
    ) {
    }

    /**
     * Docker standalone (bundled MySQL). `@` keeps open_basedir warnings away on other servers.
     */
    public function isDockerStandalone(): bool
    {
        return @file_exists(self::DOCKER_SOCKET) || @file_exists('/.dockerenv');
    }

    /**
     * @param array<string, mixed>|null $sessionFormData form data of an earlier submit, if any
     * @return array{data: array<string, mixed>, notice: ?string} notice = translation key (messages) for an info flash
     */
    public function resolve(?array $sessionFormData, bool $isDockerStandalone): array
    {
        if (!empty($sessionFormData)) {
            return ['data' => $sessionFormData, 'notice' => null];
        }

        $fromUrl = $this->fromResolvedDatabaseUrl();
        if ($fromUrl !== null) {
            return ['data' => $fromUrl, 'notice' => 'setup.database.config_loaded'];
        }

        $fromEnvLocal = $this->fromEnvLocal($isDockerStandalone);
        if ($fromEnvLocal !== null) {
            return ['data' => $fromEnvLocal, 'notice' => 'setup.database.config_loaded'];
        }

        if ($isDockerStandalone) {
            return ['data' => [
                'type' => 'mysql',
                'host' => 'localhost',
                'port' => 3306,
                'name' => $_ENV['MYSQL_DATABASE'] ?? 'isms',
                'user' => $_ENV['MYSQL_USER'] ?? 'isms',
                'password' => $_ENV['MYSQL_PASSWORD'] ?? $this->databaseProvisioner->getDockerMysqlPassword(),
                'serverVersion' => 'mariadb-11.4.0',
                'unixSocket' => self::DOCKER_SOCKET,
            ], 'notice' => 'setup.database.docker_detected'];
        }

        return ['data' => [], 'notice' => null];
    }

    /**
     * Password the Docker template shows (auto-generated one, unless the environment sets it).
     */
    public function dockerPassword(): string
    {
        return $_ENV['MYSQL_PASSWORD'] ?? $this->databaseProvisioner->getDockerMysqlPassword();
    }

    /**
     * DATABASE_URL may come from .env.prod / .env.prod.local, which the EnvironmentWriter
     * does not see — so read the resolved value.
     *
     * @return array<string, mixed>|null
     */
    private function fromResolvedDatabaseUrl(): ?array
    {
        $resolvedUrl = $_ENV['DATABASE_URL'] ?? getenv('DATABASE_URL') ?: null;
        if (!$resolvedUrl || !str_contains($resolvedUrl, '://')) {
            return null;
        }

        $parsed = @parse_url($resolvedUrl);
        if (!is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
            return null;
        }

        $scheme = strtolower($parsed['scheme']);
        $type = match (true) {
            str_starts_with($scheme, 'mysql') => 'mysql',
            str_starts_with($scheme, 'postgres') || str_starts_with($scheme, 'pgsql') => 'postgresql',
            $scheme === 'sqlite' => 'sqlite',
            default => 'mysql',
        };
        parse_str($parsed['query'] ?? '', $queryParams);

        return [
            'type' => $type,
            'host' => $parsed['host'],
            'port' => (int) ($parsed['port'] ?? ($type === 'postgresql' ? 5432 : 3306)),
            'name' => isset($parsed['path']) ? ltrim((string) $parsed['path'], '/') : 'little_isms_helper',
            'user' => isset($parsed['user']) ? urldecode((string) $parsed['user']) : 'root',
            'password' => isset($parsed['pass']) ? urldecode((string) $parsed['pass']) : '',
            'serverVersion' => $queryParams['serverVersion'] ?? ($type === 'postgresql' ? '15' : 'mariadb-11.4.0'),
            'unixSocket' => $queryParams['unix_socket'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fromEnvLocal(bool $isDockerStandalone): ?array
    {
        if (!file_exists($this->environmentWriter->getEnvLocalPath())) {
            return null;
        }

        $envVars = $this->environmentWriter->enrichFromDatabaseUrl($this->environmentWriter->readEnvLocal());
        if (empty($envVars['DB_TYPE']) && empty($envVars['DB_HOST'])) {
            return null;
        }

        // Docker standalone: empty password falls back to the auto-generated one, socket to the bundled one
        $password = $envVars['DB_PASS'] ?? '';
        if (empty($password) && $isDockerStandalone) {
            $password = $_ENV['MYSQL_PASSWORD'] ?? $this->databaseProvisioner->getDockerMysqlPassword();
        }
        $unixSocket = $envVars['DB_SOCKET'] ?? null;
        if (empty($unixSocket) && $isDockerStandalone) {
            $unixSocket = self::DOCKER_SOCKET;
        }

        return [
            'type' => $envVars['DB_TYPE'] ?? 'mysql',
            'host' => $envVars['DB_HOST'] ?? 'localhost',
            'port' => (int) ($envVars['DB_PORT'] ?? 3306),
            'name' => $envVars['DB_NAME'] ?? 'little_isms_helper',
            'user' => $envVars['DB_USER'] ?? 'root',
            'password' => $password,
            'serverVersion' => $envVars['DB_SERVER_VERSION'] ?? 'mariadb-11.4.0',
            'unixSocket' => $unixSocket,
        ];
    }
}
