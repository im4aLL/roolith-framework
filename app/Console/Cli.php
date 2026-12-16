<?php
namespace App\Console;

/**
 * CLI entry for framework maintenance commands.
 */
final class Cli
{
    /**
     * Migrate family (BC aliases) to native migration:* commands.
     *
     * @var array<string, string>
     */
    private const MIGRATE_MAP = [
        'migrate' => 'migration:run',
        'migrate:run' => 'migration:run',
        'migration:run' => 'migration:run',
        'migrate:status' => 'migration:status',
        'migration:status' => 'migration:status',
        'migrate:create' => 'migration:create',
        'migration:create' => 'migration:create',
        'migrate:rollback' => 'migration:rollback',
        'migration:rollback' => 'migration:rollback',
    ];

    /**
     * Seed family (plus seeder:* natives) to native seeder:* commands.
     *
     * @var array<string, string>
     */
    private const SEED_MAP = [
        'seed' => 'seeder:run',
        'seed:run' => 'seeder:run',
        'seeder:run' => 'seeder:run',
        'seed:status' => 'seeder:status',
        'seeder:status' => 'seeder:status',
        'seed:create' => 'seeder:create',
        'seeder:create' => 'seeder:create',
    ];

    /**
     * Help aliases handled locally.
     *
     * @var array<int, string>
     */
    private const HELP_COMMANDS = ['help', '--help', '-h'];

    /**
     * Check whether a command is handled by the framework CLI.
     *
     * @param string $command CLI command without script name.
     * @return bool True for route:list, help, and every migrate/seed key.
     */
    public static function isFrameworkCommand(string $command): bool
    {
        return $command === 'route:list'
            || $command === 'docs:generate'
            || isset(self::MIGRATE_MAP[$command])
            || isset(self::SEED_MAP[$command])
            || in_array($command, self::HELP_COMMANDS, true);
    }

    /**
     * Run the CLI with raw argv including the script name.
     *
     * @param array<int, string> $argv Raw CLI arguments including script name.
     * @return int Exit code.
     */
    public static function run(array $argv): int
    {
        $args = $argv;
        array_shift($args);
        $command = isset($args[0]) ? (string) $args[0] : '';

        if ($command === 'route:list') {
            return self::routeList();
        }

        if ($command === 'docs:generate') {
            return self::docsGenerate($args);
        }

        if (isset(self::MIGRATE_MAP[$command])) {
            return self::migrate($args);
        }

        if (isset(self::SEED_MAP[$command])) {
            return self::seed($args);
        }

        if ($command === '' || in_array($command, self::HELP_COMMANDS, true)) {
            self::printHelp();

            return 0;
        }

        return 1;
    }

    /**
     * Print CLI help text.
     *
     * @return void
     */
    public static function printHelp(): void
    {
        echo 'Roolith CLI' . PHP_EOL;
        echo '  php roolith generate <type> <Name>' . PHP_EOL;
        echo '  php roolith route:list' . PHP_EOL;
        echo '  php roolith docs:generate [output-path]' . PHP_EOL;
        echo '  php roolith migrate' . PHP_EOL;
        echo '  php roolith migrate:status [Name]' . PHP_EOL;
        echo '  php roolith migrate:create <Name>' . PHP_EOL;
        echo '  php roolith migrate:rollback <Name>' . PHP_EOL;
        echo '  php roolith seed' . PHP_EOL;
        echo '  php roolith seed:status [Name]' . PHP_EOL;
        echo '  php roolith seed:create <Name>' . PHP_EOL;
        echo '  php roolith seed:run [Name]' . PHP_EOL;
        echo '  (migration:* and seeder:* natives accepted)' . PHP_EOL;
    }

    /**
     * List routes and lint string handlers.
     *
     * @return int Exit code (0 valid, 1 invalid).
     */
    public static function routeList(): int
    {
        $basePath = self::bootFramework();

        \App\Core\RouterFactory::reset();
        $router = require $basePath . '/app/Http/routes.php';

        if (!is_object($router) || !method_exists($router, 'getRouteList')) {
            echo 'Router bootstrap failed: routes.php must return a router.' . PHP_EOL;

            return 1;
        }

        /** @var array<int, array<string, mixed>> $routes */
        $routes = $router->getRouteList();

        echo $router->formattedRouteList();

        $errors = \App\Core\RouteValidator::validateRouteList($routes);

        if ($errors === []) {
            echo 'All route handlers valid (' . count($routes) . ' routes). Prefer [Class::class, \'method\'] callable syntax.' . PHP_EOL;

            return 0;
        }

        foreach ($errors as $error) {
            echo 'INVALID: ' . $error . PHP_EOL;
        }

        return 1;
    }

    /**
     * Generate an OpenAPI 3.1.0 JSON specification file from registered routes.
     *
     * @param array<int, string> $args CLI arguments without script name.
     * @return int Exit code (0 success, 1 failure).
     */
    public static function docsGenerate(array $args): int
    {
        if (count($args) > 2) {
            echo 'Usage: php roolith docs:generate [output-path]' . PHP_EOL;

            return 1;
        }

        $basePath = self::bootFramework();
        $rawTarget = isset($args[1]) ? trim((string) $args[1]) : '';

        if (str_contains($rawTarget, "\0")) {
            echo 'Invalid output path.' . PHP_EOL;

            return 1;
        }

        if ($rawTarget === '') {
            $outputPath = $basePath . '/storage/openapi.json';
        } elseif (str_starts_with($rawTarget, '/') || preg_match('/^[a-zA-Z]:[\\\\\\/]/', $rawTarget) === 1) {
            $outputPath = $rawTarget;
        } else {
            $outputPath = $basePath . '/' . ltrim(str_replace('\\', '/', $rawTarget), '/');
        }

        \App\Core\RouterFactory::reset();
        $router = require $basePath . '/app/Http/routes.php';

        if (!is_object($router) || !method_exists($router, 'getRouteList')) {
            echo 'Router bootstrap failed: routes.php must return a router.' . PHP_EOL;

            return 1;
        }

        /** @var array<int, array<string, mixed>> $routes */
        $routes = $router->getRouteList();
        $generator = new \App\Core\OpenApi\OpenApiGenerator();
        $spec = $generator->generate($routes);
        $json = $generator->generateJson($routes, true);

        $directory = dirname($outputPath);

        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            echo 'Failed to create output directory: ' . $directory . PHP_EOL;

            return 1;
        }

        if (file_put_contents($outputPath, $json . PHP_EOL) === false) {
            echo 'Failed to write OpenAPI specification to: ' . $outputPath . PHP_EOL;

            return 1;
        }

        $pathCount = is_array($spec['paths'] ?? null) ? count($spec['paths']) : 0;
        echo 'OpenAPI specification generated: ' . $outputPath . ' (' . $pathCount . ' paths).' . PHP_EOL;

        return 0;
    }

    /**
     * Boot framework paths, environment variables, constants, and helpers.
     *
     * @return string Resolved application root path.
     */
    private static function bootFramework(): string
    {
        if (!defined('APP_ROOT')) {
            define('APP_ROOT', dirname(__DIR__, 2));
        }

        $basePath = defined('APP_ROOT') ? (string) APP_ROOT : dirname(__DIR__, 2);

        require_once $basePath . '/vendor/autoload.php';

        \App\Core\Env::load($basePath);
        require_once $basePath . '/constant.php';

        $cmsConstantPath = $basePath . '/cms-constant.php';
        if (defined('APP_ENABLE_CMS') && APP_ENABLE_CMS && is_file($cmsConstantPath) && is_readable($cmsConstantPath)) {
            require_once $cmsConstantPath;
        }

        require_once $basePath . '/app/Utils/functions.php';

        return $basePath;
    }

    /**
     * Boot framework paths plus config and return the database section.
     *
     * @return array<string, mixed>|null Database config, or null when invalid.
     */
    private static function bootDatabaseConfig(): array|null
    {
        $basePath = self::bootFramework();
        $config = require $basePath . '/config/config.php';

        if (!is_array($config)) {
            echo 'Invalid config/config.php.' . PHP_EOL;

            return null;
        }

        $database = isset($config['database']) && is_array($config['database']) ? $config['database'] : null;

        if ($database === null) {
            echo 'Database connection failed.' . PHP_EOL;

            return null;
        }

        return $database;
    }

    /**
     * Run migration subcommands via roolith/migration.
     *
     * @param array<int, string> $args CLI arguments without script name.
     * @return int Exit code (0 success, 1 failure).
     */
    public static function migrate(array $args): int
    {
        try {
            if (count($args) > 2) {
                echo 'Usage: php roolith migrate[:status|:create|:run] [Name], php roolith migrate:rollback <Name>' . PHP_EOL;

                return 1;
            }

            $database = self::bootDatabaseConfig();

            if ($database === null) {
                return 1;
            }

            $sub = isset($args[0]) ? (string) $args[0] : 'migrate';
            $name = isset($args[1]) ? trim((string) $args[1]) : '';
            $map = self::MIGRATE_MAP;

            if (!isset($map[$sub])) {
                echo 'Usage: php roolith migrate[:status|:create|:run] [Name], php roolith migrate:rollback <Name>' . PHP_EOL;

                return 1;
            }

            $migration = \App\Database\MigrationFactory::forMigrations(null, null, $database);

            return $migration->run(['roolith', $map[$sub], $name]);
        } catch (\Throwable $e) {
            echo 'Migration failed: ' . substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 500) . PHP_EOL;

            return 1;
        }
    }

    /**
     * Run seeder subcommands via roolith/migration.
     *
     * @param array<int, string> $args CLI arguments without script name.
     * @return int Exit code (0 success, 1 failure).
     */
    public static function seed(array $args): int
    {
        try {
            if (count($args) > 2) {
                echo 'Usage: php roolith seed[:status|:create|:run] [Name]' . PHP_EOL;

                return 1;
            }

            $database = self::bootDatabaseConfig();

            if ($database === null) {
                return 1;
            }

            $sub = isset($args[0]) ? (string) $args[0] : 'seed';
            $name = isset($args[1]) ? trim((string) $args[1]) : '';
            $map = self::SEED_MAP;

            if (!isset($map[$sub])) {
                echo 'Usage: php roolith seed[:status|:create|:run] [Name]' . PHP_EOL;

                return 1;
            }

            $seeder = \App\Database\MigrationFactory::forSeeders(null, null, $database);

            return $seeder->run(['roolith', $map[$sub], $name]);
        } catch (\Throwable $e) {
            echo 'Seeder failed: ' . substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 500) . PHP_EOL;

            return 1;
        }
    }
}
