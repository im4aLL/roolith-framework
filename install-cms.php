<?php

declare(strict_types=1);

/**
 * Interactive Roolith CMS installer script.
 *
 * Extracts installer.zip into the project root (stripping the leading
 * "installer/" directory prefix), handles file conflicts interactively,
 * optionally enables APP_ENABLE_CMS in .env, installs missing frontend
 * dependencies, and guides the user through the remaining manual SQL import.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from the command line.\n");
    exit(1);
}

if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "The PHP zip extension (ZipArchive) is required.\n");
    exit(1);
}

exit(runInstaller($argv ?? []));

/**
 * Entry point for the interactive CMS installer CLI.
 *
 * @param array<int, string> $argv CLI arguments.
 * @return int Exit status code.
 */
function runInstaller(array $argv): int
{
    $options = parseCliOptions($argv);

    if ($options['help']) {
        printUsage();
        return 0;
    }

    $zipPath = $options['zip'];
    $targetDir = rtrim($options['target'], '/\\');
    $assumeYes = $options['yes'];

    if (!is_file($zipPath)) {
        fwrite(STDERR, "Archive not found: {$zipPath}\n");
        return 1;
    }

    if (!is_dir($targetDir)) {
        fwrite(STDERR, "Target directory does not exist: {$targetDir}\n");
        return 1;
    }

    $zip = new ZipArchive();
    $openResult = $zip->open($zipPath);
    if ($openResult !== true) {
        fwrite(STDERR, "Failed to open archive (code {$openResult}): {$zipPath}\n");
        return 1;
    }

    try {
        $entries = collectZipEntries($zip);
    } catch (RuntimeException $e) {
        $zip->close();
        fwrite(STDERR, $e->getMessage() . "\n");
        return 1;
    }

    if ($entries === []) {
        $zip->close();
        fwrite(STDOUT, "No files found in archive.\n");
        return 0;
    }

    printBanner($zipPath, $targetDir, count($entries));

    $conflicts = findConflicts($entries, $targetDir);
    $conflictMode = 'overwrite';

    if ($conflicts !== []) {
        printConflictWarning($conflicts);
        $conflictMode = promptConflictAction();

        if ($conflictMode === 'abort') {
            $zip->close();
            fwrite(STDOUT, "Installation aborted. No files were modified.\n");
            return 1;
        }
    } elseif (!$assumeYes) {
        $proceed = promptYesNo('Proceed with extracting ' . count($entries) . ' files?', true);
        if (!$proceed) {
            $zip->close();
            fwrite(STDOUT, "Installation aborted. No files were modified.\n");
            return 0;
        }
    }

    $stats = extractEntries($zip, $entries, $targetDir, $conflictMode);
    $zip->close();

    if ($stats['errors'] > 0) {
        fwrite(STDERR, "Extraction finished with {$stats['errors']} error(s). Archive was not deleted.\n");
        return 1;
    }

    fwrite(STDOUT, sprintf(
        "\nExtracted files: %d created, %d overwritten, %d saved as .new.\n",
        $stats['created'],
        $stats['overwritten'],
        $stats['renamed']
    ));

    $envEnabled = handleEnvConfiguration($targetDir, $assumeYes);
    $npmState = handleFrontendDependencies($targetDir, $assumeYes);
    handleArchiveCleanup($zipPath, $assumeYes);

    printNextSteps($envEnabled, $npmState['missingPackages'], $npmState['assetsBuilt']);

    return 0;
}

/**
 * Parses CLI options (--zip=, --target=, --yes / -y, --help / -h).
 *
 * @param array<int, string> $argv CLI arguments.
 * @return array{zip: string, target: string, yes: bool, help: bool}
 */
function parseCliOptions(array $argv): array
{
    $zip = __DIR__ . DIRECTORY_SEPARATOR . 'installer.zip';
    $target = __DIR__;
    $yes = false;
    $help = false;

    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--zip=')) {
            $zip = substr($arg, 6);
        } elseif (str_starts_with($arg, '--target=')) {
            $target = substr($arg, 9);
        } elseif ($arg === '--yes' || $arg === '-y') {
            $yes = true;
        } elseif ($arg === '--help' || $arg === '-h') {
            $help = true;
        }
    }

    return [
        'zip' => $zip,
        'target' => $target,
        'yes' => $yes,
        'help' => $help,
    ];
}

/**
 * Prints CLI usage help.
 *
 * @return void
 */
function printUsage(): void
{
    fwrite(STDOUT, <<<'TEXT'
Usage: php install-cms.php [options]

Options:
  --zip=<path>      Path to installer.zip (default: ./installer.zip)
  --target=<dir>    Target project root directory (default: current script directory)
  -y, --yes         Skip confirmation prompts when there are no file conflicts
  -h, --help        Show this help message

TEXT);
}

/**
 * Prints an overview banner before extraction begins.
 *
 * @param string $zipPath Path to the archive.
 * @param string $targetDir Target root directory.
 * @param int $fileCount Number of files in the archive.
 * @return void
 */
function printBanner(string $zipPath, string $targetDir, int $fileCount): void
{
    fwrite(STDOUT, "\n=== Roolith CMS Installer ===\n");
    fwrite(STDOUT, "Archive : {$zipPath} ({$fileCount} files)\n");
    fwrite(STDOUT, "Target  : {$targetDir}\n\n");
}

/**
 * Collects file entries from the zip archive with the "installer/" prefix stripped.
 *
 * @param ZipArchive $zip Opened zip archive.
 * @return array<int, array{index: int, relativePath: string}>
 */
function collectZipEntries(ZipArchive $zip): array
{
    $entries = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $rawName = $zip->getNameIndex($i);
        if ($rawName === false || str_ends_with($rawName, '/')) {
            continue;
        }

        $relativePath = normalizeEntryPath($rawName);
        if ($relativePath === '') {
            continue;
        }

        $entries[] = [
            'index' => $i,
            'relativePath' => $relativePath,
        ];
    }

    return $entries;
}

/**
 * Normalizes a zip entry path, stripping a leading "installer/" directory and guarding against traversal.
 *
 * @param string $rawName Raw entry name from the zip archive.
 * @return string Normalized relative path.
 */
function normalizeEntryPath(string $rawName): string
{
    $normalized = str_replace('\\', '/', $rawName);
    $normalized = ltrim($normalized, '/');

    if (str_starts_with($normalized, 'installer/')) {
        $normalized = substr($normalized, strlen('installer/'));
    } elseif ($normalized === 'installer') {
        return '';
    }

    $parts = array_filter(explode('/', $normalized), static fn (string $part): bool => $part !== '' && $part !== '.');
    foreach ($parts as $part) {
        if ($part === '..') {
            throw new RuntimeException("Unsafe path in archive: {$rawName}");
        }
    }

    return implode('/', $parts);
}

/**
 * Finds archive entries whose destination path already exists on disk.
 *
 * @param array<int, array{index: int, relativePath: string}> $entries Archive file entries.
 * @param string $targetDir Target root directory.
 * @return array<int, string> List of conflicting relative paths.
 */
function findConflicts(array $entries, string $targetDir): array
{
    $conflicts = [];

    foreach ($entries as $entry) {
        $destPath = $targetDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $entry['relativePath']);
        if (file_exists($destPath) || is_link($destPath)) {
            $conflicts[] = $entry['relativePath'];
        }
    }

    return $conflicts;
}

/**
 * Prints a warning listing all conflicting files.
 *
 * @param array<int, string> $conflicts Conflicting relative paths.
 * @return void
 */
function printConflictWarning(array $conflicts): void
{
    $count = count($conflicts);
    fwrite(STDOUT, "Warning: {$count} existing file(s) conflict with files in the archive:\n");
    foreach ($conflicts as $path) {
        fwrite(STDOUT, "  - {$path}\n");
    }
    fwrite(STDOUT, "\n");
}

/**
 * Prompts the user once for how to handle all conflicting files.
 *
 * @return string One of 'overwrite', 'keep_both', or 'abort'.
 */
function promptConflictAction(): string
{
    while (true) {
        fwrite(STDOUT, "How would you like to handle conflicts? [o]verwrite / [k]eep both (.new) / [a]bort: ");
        $line = fgets(STDIN);

        if ($line === false) {
            return 'abort';
        }

        $choice = strtolower(trim($line));

        if ($choice === 'o' || $choice === 'overwrite') {
            return 'overwrite';
        }

        if ($choice === 'k' || $choice === 'keep' || $choice === 'keep both') {
            return 'keep_both';
        }

        if ($choice === 'a' || $choice === 'abort') {
            return 'abort';
        }

        fwrite(STDOUT, "Invalid choice. Please enter 'o', 'k', or 'a'.\n");
    }
}

/**
 * Prompts the user for a yes/no answer with a default value.
 *
 * @param string $question Prompt text without the [Y/n] suffix.
 * @param bool $default Default answer when the user presses Enter.
 * @return bool True for yes, false for no.
 */
function promptYesNo(string $question, bool $default): bool
{
    $suffix = $default ? '[Y/n]' : '[y/N]';

    while (true) {
        fwrite(STDOUT, "{$question} {$suffix}: ");
        $line = fgets(STDIN);

        if ($line === false) {
            return $default;
        }

        $choice = strtolower(trim($line));
        if ($choice === '') {
            return $default;
        }

        if ($choice === 'y' || $choice === 'yes') {
            return true;
        }

        if ($choice === 'n' || $choice === 'no') {
            return false;
        }

        fwrite(STDOUT, "Invalid choice. Please enter 'y' or 'n'.\n");
    }
}

/**
 * Extracts all archive entries into the target directory according to the chosen conflict mode.
 *
 * @param ZipArchive $zip Opened zip archive.
 * @param array<int, array{index: int, relativePath: string}> $entries Archive file entries.
 * @param string $targetDir Target root directory.
 * @param string $conflictMode One of 'overwrite' or 'keep_both'.
 * @return array{created: int, overwritten: int, renamed: int, errors: int}
 */
function extractEntries(ZipArchive $zip, array $entries, string $targetDir, string $conflictMode): array
{
    $stats = [
        'created' => 0,
        'overwritten' => 0,
        'renamed' => 0,
        'errors' => 0,
    ];

    foreach ($entries as $entry) {
        $destPath = $targetDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $entry['relativePath']);
        $exists = file_exists($destPath) || is_link($destPath);

        if ($exists && $conflictMode === 'keep_both') {
            $destPath = resolveNewFilePath($destPath);
            $category = 'renamed';
        } elseif ($exists) {
            $category = 'overwritten';
        } else {
            $category = 'created';
        }

        if (!writeZipEntryToFile($zip, $entry['index'], $destPath)) {
            fwrite(STDERR, "Failed to write file: {$destPath}\n");
            $stats['errors']++;
            continue;
        }

        $stats[$category]++;
    }

    return $stats;
}

/**
 * Resolves a non-colliding .new file path when keeping both files.
 *
 * @param string $destPath Original conflicting destination path.
 * @return string Destination path with .new (or .new.N if .new already exists).
 */
function resolveNewFilePath(string $destPath): string
{
    $candidate = $destPath . '.new';
    if (!file_exists($candidate) && !is_link($candidate)) {
        return $candidate;
    }

    $counter = 1;
    while (file_exists($candidate . '.' . $counter) || is_link($candidate . '.' . $counter)) {
        $counter++;
    }

    return $candidate . '.' . $counter;
}

/**
 * Streams a single zip entry to the destination file path.
 *
 * @param ZipArchive $zip Opened zip archive.
 * @param int $index Entry index inside the zip archive.
 * @param string $destPath Destination file path on disk.
 * @return bool True on success, false on failure.
 */
function writeZipEntryToFile(ZipArchive $zip, int $index, string $destPath): bool
{
    $parentDir = dirname($destPath);
    if (!is_dir($parentDir) && !mkdir($parentDir, 0755, true) && !is_dir($parentDir)) {
        return false;
    }

    $stream = $zip->getStreamIndex($index);
    if ($stream === false) {
        return false;
    }

    $out = fopen($destPath, 'wb');
    if ($out === false) {
        fclose($stream);
        return false;
    }

    $copied = stream_copy_to_stream($stream, $out);
    fclose($stream);
    fclose($out);

    return $copied !== false;
}

/**
 * Interactively offers to enable APP_ENABLE_CMS=1 in the target project's .env file.
 *
 * @param string $targetDir Target project root directory.
 * @param bool $assumeYes Whether to accept the default without prompting.
 * @return bool True if APP_ENABLE_CMS=1 is enabled in .env after this step.
 */
function handleEnvConfiguration(string $targetDir, bool $assumeYes): bool
{
    $envPath = $targetDir . DIRECTORY_SEPARATOR . '.env';
    if (!is_file($envPath) || !is_readable($envPath)) {
        return false;
    }

    $content = file_get_contents($envPath);
    if ($content === false) {
        return false;
    }

    if (preg_match('/^\s*APP_ENABLE_CMS\s*=\s*(?:1|true)\s*$/mi', $content) === 1) {
        fwrite(STDOUT, "CMS is already enabled in .env (APP_ENABLE_CMS=1).\n");
        return true;
    }

    $enable = $assumeYes ? true : promptYesNo('Enable CMS in .env (set APP_ENABLE_CMS=1)?', true);
    if (!$enable) {
        return false;
    }

    $updated = enableCmsInEnvContent($content);
    if (file_put_contents($envPath, $updated) === false) {
        fwrite(STDERR, "Failed to update .env at {$envPath}.\n");
        return false;
    }

    fwrite(STDOUT, "Updated .env with APP_ENABLE_CMS=1.\n");
    return true;
}

/**
 * Updates .env file contents to set APP_ENABLE_CMS=1.
 *
 * @param string $content Existing .env contents.
 * @return string Updated .env contents.
 */
function enableCmsInEnvContent(string $content): string
{
    $count = 0;
    $updated = preg_replace('/^\s*#?\s*APP_ENABLE_CMS\s*=.*$/m', 'APP_ENABLE_CMS=1', $content, 1, $count);

    if ($updated !== null && $count > 0) {
        return $updated;
    }

    $separator = str_ends_with($content, "\n") || $content === '' ? '' : "\n";
    return $content . $separator . "APP_ENABLE_CMS=1\n";
}

/**
 * Checks package.json for CMS frontend packages and interactively offers to install and build them.
 *
 * @param string $targetDir Target project root directory.
 * @param bool $assumeYes Whether running in non-interactive mode.
 * @return array{missingPackages: array<int, string>, assetsBuilt: bool}
 */
function handleFrontendDependencies(string $targetDir, bool $assumeYes): array
{
    $required = ['jquery', 'quill', 'roolith-css'];
    $packageJsonPath = $targetDir . DIRECTORY_SEPARATOR . 'package.json';

    if (!is_file($packageJsonPath) || !is_readable($packageJsonPath)) {
        return ['missingPackages' => $required, 'assetsBuilt' => false];
    }

    $raw = file_get_contents($packageJsonPath);
    $decoded = $raw !== false ? json_decode($raw, true) : null;
    if (!is_array($decoded)) {
        return ['missingPackages' => $required, 'assetsBuilt' => false];
    }

    $installed = array_merge(
        is_array($decoded['dependencies'] ?? null) ? array_keys($decoded['dependencies']) : [],
        is_array($decoded['devDependencies'] ?? null) ? array_keys($decoded['devDependencies']) : []
    );

    $missing = array_values(array_diff($required, $installed));
    $assetsBuilt = false;

    if ($assumeYes) {
        return ['missingPackages' => $missing, 'assetsBuilt' => false];
    }

    if ($missing !== []) {
        $list = implode(', ', $missing);
        if (promptYesNo("Install missing CMS frontend packages ({$list}) via npm?", true)) {
            $exitCode = runExternalCommand(array_merge(['npm', 'install'], $missing), $targetDir);
            if ($exitCode === 0) {
                $missing = [];
            } else {
                fwrite(STDERR, "npm install exited with code {$exitCode}. You can run it manually later.\n");
            }
        }
    }

    $hasBuildScript = is_array($decoded['scripts'] ?? null) && isset($decoded['scripts']['build']);
    if ($missing === [] && $hasBuildScript) {
        if (promptYesNo('Build frontend assets now (npm run build)?', false)) {
            $exitCode = runExternalCommand(['npm', 'run', 'build'], $targetDir);
            if ($exitCode === 0) {
                $assetsBuilt = true;
            } else {
                fwrite(STDERR, "npm run build exited with code {$exitCode}. You can run it manually later.\n");
            }
        }
    }

    return ['missingPackages' => $missing, 'assetsBuilt' => $assetsBuilt];
}

/**
 * Runs an external command with inherited stdio in the given working directory.
 *
 * @param array<int, string> $command Command and arguments.
 * @param string $workingDir Working directory for the subprocess.
 * @return int Subprocess exit code.
 */
function runExternalCommand(array $command, string $workingDir): int
{
    $descriptors = [
        0 => STDIN,
        1 => STDOUT,
        2 => STDERR,
    ];

    $process = proc_open($command, $descriptors, $pipes, $workingDir);
    if (!is_resource($process)) {
        return 1;
    }

    return proc_close($process);
}

/**
 * Prompts whether to delete the installer archive after extraction.
 *
 * @param string $zipPath Path to installer.zip.
 * @param bool $assumeYes Whether to delete without prompting.
 * @return void
 */
function handleArchiveCleanup(string $zipPath, bool $assumeYes): void
{
    $zipName = basename($zipPath);
    $delete = $assumeYes ? true : promptYesNo("Delete {$zipName} now?", true);

    if (!$delete) {
        fwrite(STDOUT, "Kept {$zipName}.\n");
        return;
    }

    if (!unlink($zipPath)) {
        fwrite(STDERR, "Warning: failed to delete {$zipPath}.\n");
        return;
    }

    fwrite(STDOUT, "Deleted {$zipName}.\n");
}

/**
 * Prints the remaining manual steps after installation completes.
 *
 * @param bool $envEnabled Whether APP_ENABLE_CMS=1 is already set in .env.
 * @param array<int, string> $missingPackages Frontend packages still needing installation.
 * @param bool $assetsBuilt Whether frontend assets were already built.
 * @return void
 */
function printNextSteps(bool $envEnabled, array $missingPackages, bool $assetsBuilt): void
{
    fwrite(STDOUT, "\n=== Next Steps ===\n");
    $step = 1;

    fwrite(STDOUT, "{$step}. Configure your database credentials in .env (DB_HOST, DB_NAME, DB_USER, DB_PASS).\n");
    $step++;

    fwrite(STDOUT, "{$step}. Import one of the SQL files into your database:\n");
    fwrite(STDOUT, "   - cms-install.sql (clean CMS install)\n");
    fwrite(STDOUT, "   - cms-with-sample-data.sql (CMS with sample data)\n");
    $step++;

    fwrite(STDOUT, "{$step}. Log in to the admin panel with admin@roolith.com / 123456 and change the password immediately.\n");
    $step++;

    if (!$envEnabled) {
        fwrite(STDOUT, "{$step}. Enable CMS mode in .env by setting: APP_ENABLE_CMS=1\n");
        $step++;
    }

    if ($missingPackages !== []) {
        fwrite(STDOUT, "{$step}. Install CMS frontend dependencies: npm install " . implode(' ', $missingPackages) . "\n");
        $step++;
    }

    if (!$assetsBuilt) {
        fwrite(STDOUT, "{$step}. Compile frontend assets: npm run build\n");
        $step++;
    }

    fwrite(STDOUT, "{$step}. Add the following \"csp\" configuration in config/config.php:\n");
    fwrite(STDOUT, <<<'TEXT'
    "csp" => [
        "style-src" => ["'unsafe-inline'", "https://cdn.jsdelivr.net", "https://fonts.googleapis.com", "https://cdnjs.cloudflare.com"],
        "font-src" => ["https://cdn.jsdelivr.net", "https://fonts.gstatic.com"],
        "img-src" => ["data:", "https://www.gravatar.com", "https://static.cdnlogo.com"],
        "script-src" => ["https://cdnjs.cloudflare.com", "https://cdn.jsdelivr.net"],
        "connect-src" => ["https://cdn.jsdelivr.net"],
        "frame-src" => ["https://youtube.com", "https://www.youtube.com", "https://www.youtube-nocookie.com"]
    ]

TEXT);
    $step++;

    fwrite(STDOUT, "{$step}. If you run PHPStan (composer analyse), add cms-constant.php under scanFiles in phpstan.neon:\n");
    fwrite(STDOUT, "    scanFiles:\n");
    fwrite(STDOUT, "        - index.php\n");
    fwrite(STDOUT, "        - constant.php\n");
    fwrite(STDOUT, "        - cms-constant.php\n");
    $step++;

    fwrite(STDOUT, "{$step}. WARNING: Delete cms-install.sql, cms-with-sample-data.sql, and install-cms.php once installation is complete so SQL dumps and installer scripts are not left in the webroot.\n\n");
}
