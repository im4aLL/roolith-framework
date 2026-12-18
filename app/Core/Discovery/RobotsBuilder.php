<?php
namespace App\Core\Discovery;

/**
 * Generates robots.txt directives with environment-aware defaults and custom hooks.
 */
final class RobotsBuilder
{
    /**
     * Build the robots.txt response body.
     *
     * @param DiscoveryConfig $config Discovery configuration.
     * @return string Plain-text robots.txt body.
     */
    public function build(DiscoveryConfig $config): string
    {
        $lines = ['User-agent: *'];

        if ($config->robotsAllowIndexing()) {
            $lines[] = 'Allow: /';

            foreach ($config->robotsDisallow() as $path) {
                $sanitized = $this->_sanitizeLine($path);

                if ($sanitized !== '') {
                    $lines[] = 'Disallow: ' . $sanitized;
                }
            }
        } else {
            $lines[] = 'Disallow: /';
        }

        foreach ($config->robotsExtraRules() as $rule) {
            $sanitized = $this->_sanitizeLine($rule);

            if ($sanitized !== '') {
                $lines[] = $sanitized;
            }
        }

        $lines = $this->_applyCustomizers($lines);

        if ($config->isSitemapEnabled() && $config->baseUrl() !== '' && !$this->_hasSitemapDirective($lines)) {
            $lines[] = 'Sitemap: ' . $config->baseUrl() . '/sitemap.xml';
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * Run registered DiscoveryRegistry robots.txt customizers safely.
     *
     * @param array<int, string> $lines Base directive lines.
     * @return array<int, string> Customized directive lines.
     */
    private function _applyCustomizers(array $lines): array
    {
        foreach (DiscoveryRegistry::robotsCustomizers() as $customizer) {
            $result = $customizer($lines);

            if (is_array($result)) {
                $next = [];

                foreach ($result as $line) {
                    if (!is_string($line)) {
                        continue;
                    }

                    $sanitized = $this->_sanitizeLine($line);

                    if ($sanitized !== '') {
                        $next[] = $sanitized;
                    }
                }

                $lines = $next;
            } elseif (is_string($result)) {
                $split = preg_split('/\r?\n/', $result);

                if (is_array($split)) {
                    foreach ($split as $line) {
                        $sanitized = $this->_sanitizeLine($line);

                        if ($sanitized !== '') {
                            $lines[] = $sanitized;
                        }
                    }
                }
            }
        }

        return $lines;
    }

    /**
     * Check whether any directive line already declares a Sitemap entry.
     *
     * @param array<int, string> $lines Directive lines.
     * @return bool
     */
    private function _hasSitemapDirective(array $lines): bool
    {
        foreach ($lines as $line) {
            if (stripos(ltrim($line), 'Sitemap:') === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Strip CR/LF and null bytes from a single robots.txt line.
     *
     * @param string $value Raw line value.
     * @return string
     */
    private function _sanitizeLine(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', $value));
    }
}
