# CMS installer

The optional CMS admin sources ship as `installer.zip`, which stays tracked in git for reference and local install (308K, owner decision Sep 2026). The zip is opaque and cannot be reviewed, so it is omitted from distribution artifacts via `composer create-project` exclusions. CMS mode is an explicit opt-in via the `APP_ENABLE_CMS` env flag.

## Interactive CLI installer (`install-cms.php`)

For local installs, run the interactive CLI installer from the project root (requires PHP CLI with the `zip` extension):

```bash
php install-cms.php
```

Available options:

| Option | Description |
| --- | --- |
| `--zip=<path>` | Path to `installer.zip` (default: `./installer.zip`) |
| `--target=<dir>` | Target project root directory (default: script directory) |
| `-y`, `--yes` | Skip confirmation prompts when there are no file conflicts |
| `-h`, `--help` | Show usage help |

What `install-cms.php` does:

1. Extracts `installer.zip` into the target directory, stripping the leading `installer/` prefix and guarding against path traversal.
2. Checks for existing files that would be overwritten and, when conflicts exist, prompts once to `[o]verwrite`, `[k]eep both (.new)`, or `[a]bort`.
3. Offers to set `APP_ENABLE_CMS=1` in `.env`.
4. Inspects `package.json` for CMS frontend dependencies (`jquery`, `quill`, `roolith-css`), and in interactive mode offers to run `npm install` for missing packages and `npm run build` (skipped under `--yes` and printed in next steps instead).
5. Offers to delete `installer.zip` once extraction succeeds.
6. Prints the remaining manual steps: configure database credentials (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`) in `.env`, import `cms-install.sql` (clean) or `cms-with-sample-data.sql` (with sample data), log in at the admin panel with `admin@roolith.com` / `123456` and change the password immediately, run any skipped `npm` steps, add the CMS `csp` configuration to `config/config.php`, add `cms-constant.php` to `scanFiles` in `phpstan.neon` (if using `composer analyse`), and delete `cms-install.sql`, `cms-with-sample-data.sql`, and `install-cms.php` when finished.

## Enabling CMS

1. Run `php install-cms.php` or manually extract the CMS release asset for your version (see Release asset flow below).
2. Configure database credentials and enable CMS in `.env` (`APP_ENABLE_CMS=1` is set automatically if you accept the installer prompt):

```ini
APP_ENABLE_CMS=1
DB_HOST=127.0.0.1
DB_NAME=roolith_cms
DB_USER=root
DB_PASS=
```

3. Import either `cms-install.sql` (clean) or `cms-with-sample-data.sql` (with sample data) into your database. **Warning:** delete `cms-install.sql`, `cms-with-sample-data.sql`, and `install-cms.php` once installation is complete so SQL dumps and installer scripts are not left in the webroot.

4. Add the CMS `csp` configuration in `config/config.php`:

```php
"csp" => [
    "style-src" => ["'unsafe-inline'", "https://cdn.jsdelivr.net", "https://fonts.googleapis.com", "https://cdnjs.cloudflare.com"],
    "font-src" => ["https://cdn.jsdelivr.net", "https://fonts.gstatic.com"],
    "img-src" => ["data:", "https://www.gravatar.com", "https://static.cdnlogo.com"],
    "script-src" => ["https://cdnjs.cloudflare.com", "https://cdn.jsdelivr.net"],
    "connect-src" => ["https://cdn.jsdelivr.net"],
    "frame-src" => ["https://youtube.com", "https://www.youtube.com", "https://www.youtube-nocookie.com"]
]
```

5. If you run PHPStan (`composer analyse`), add `cms-constant.php` under `scanFiles` in `phpstan.neon`:

```neon
scanFiles:
    - index.php
    - constant.php
    - cms-constant.php
```

6. Core mounts `app/Http/cms-routes.php` plus `app/Utils/Admin/functions.php` only when the flag is on and those files exist. Missing files are skipped so core boots without the asset. The legacy `cms-constant.php` file is still loaded when present for existing deploys.

## Included admin panel features

Version 5.4.0 adds the following features to the optional CMS admin panel:

- **Log Viewer (`/admin/logs`):** Inspect application log files directly in the admin panel with streamed downloads via `Response::streamFile()` (see [Logging](/logging)).
- **Admin Themes:** Built-in theme presets (Indigo, Emerald, Amber, and Rose) for customizing the admin panel appearance.
- **Login brute-force protection & audit log (`/admin/security/login-attempts`):** Server-side IP and email rate limiting, lockout responses, idle session timeout, and a searchable audit log of recent attempts (see [Security](/security#admin-panel-authentication-brute-force-protection)).
- **Dashboard banners:** Dismissible and restorable status/alert banners on the admin dashboard.
- **Rich text editor enhancements:** Added inline `<code>` formatting and JSON code block language support.

## Release asset flow

Publish `installer.zip` as a GitHub Release asset with a checksum published alongside in the release notes; no checksum sidecar is tracked in git (owner decision Sep 2026):

```bash
# Maintainer: attach to a release (example v1.2.0)
gh release upload v1.2.0 installer.zip --clobber
shasum -a 256 installer.zip
# paste the printed hash into the release notes as the checksum

# Deployer: fetch plus verify plus extract
gh release download v1.2.0 --pattern 'installer.zip' --dir /tmp
shasum -a 256 /tmp/installer.zip  # compare with the hash in the release notes
php install-cms.php --zip=/tmp/installer.zip
```

Tracked binary (kept in git per owner decision Sep 2026, for reference and local install only - never ships in dist):

- Size: 308K, 1030855 bytes unpacked, 138 files
- SHA256: `d3ed4b9e06eeb5befc38e0b3c8bc7b59f51a58acd325b94a5ada908bd3ca266a`
- Top paths: `installer/cms-constant.php`, `installer/cms-install.sql`, `installer/cms-with-sample-data.sql`, `installer/app/Http/cms-routes.php`, `installer/app/Controllers/Admin/`, `installer/app/Models/Admin/`, `installer/app/Services/Admin/`, `installer/app/Utils/Admin/`, `installer/source/js/admin/admin.js`, `installer/source/scss/admin/admin.scss`, `installer/views/admin/`, `installer/tests/`

New releases MUST publish a fresh checksum; do not reuse the hash above.

## Why `/installer.zip` 404s

`.htaccess` denies `installer.zip` with `RedirectMatch 404` so existence is hidden:

```
curl -i http://localhost:8080/installer.zip  # -> 404
```

The file is also excluded from distribution:

- `.gitattributes`: `/installer.zip export-ignore` (GitHub archives omit it)
- `composer.json` `archive.exclude`: `installer.zip`, `.github`, `documentation`, `tests` (composer archives omit them)
- `.dockerignore`: `installer.zip` (lean build context only)
- `.htaccess`: `RedirectMatch 404` so the tracked binary stays hidden over HTTP

Note: `composer.json` `archive.exclude` omits `tests` entirely while `.gitattributes` keeps `/tests/.gitkeep` via `-export-ignore`. This difference is intentional: git needs `.gitkeep` to preserve the otherwise-empty `tests/` directory, while distribution archives omit tests entirely.

Verify local tracked state plus distribution absence:

```bash
git ls-files | grep -x installer.zip  # -> tracked locally
git archive HEAD | tar -t | grep -E "^installer\.zip$" || echo "no installer.zip in archive"  # -> absent from git archive
composer archive --format=zip --file=/tmp/roolith-test && unzip -l /tmp/roolith-test.zip | grep -E "installer\.zip" || echo "no installer.zip in composer archive"  # -> absent from composer archive
shasum -a 256 installer.zip  # -> checksum on demand, no sidecar file tracked
```
