<?php
namespace App\Controllers;

use App\Core\Log;
use App\Core\TemplateEngineFactory;
use Roolith\Configuration\Config;
use Roolith\Configuration\Exception\InvalidArgumentException;
use Roolith\Template\Engine\Exceptions\Exception as TemplateException;
use Roolith\Template\Engine\Interfaces\ViewInterface;
use Throwable;

/**
 * Base controller with view plus JSON helpers.
 */
class Controller
{
    /**
     * Template engine instance.
     *
     * @var ViewInterface
     */
    private ViewInterface $templateEngine;

    /**
     * Controller constructor.
     *
     * @throws \App\Core\Exceptions\Exception When baseUrl is not configured.
     */
    public function __construct()
    {
        $this->templateEngine = TemplateEngineFactory::getInstance();

        try {
            $this->templateEngine->setBaseUrl(Config::get('baseUrl'));
        } catch (InvalidArgumentException $e) {
            throw new \App\Core\Exceptions\Exception("`baseUrl` is not defined!", 0, $e);
        }
    }

    /**
     * Render template engine
     *
     * @param string $filename View name.
     * @param array<string, mixed> $data View data.
     * @return string Rendered HTML.
     * @throws \App\Core\Exceptions\Exception When rendering fails.
     */
    public function view(string $filename, array $data = []): string
    {
        try {
            $rendered = $this->templateEngine->compile($filename, $data);

            try {
                Log::info('view rendered', ['view' => substr($filename, 0, 200)]);
            } catch (\Throwable) {
            }

            return $rendered;
        } catch (TemplateException $e) {
            $detail = substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 500);

            try {
                Log::error('view render failed', ['view' => substr($filename, 0, 200), 'error' => $detail]);
            } catch (\Throwable) {
            }

            error_log('[Roolith Controller] Failed rendering view \'' . $filename . '\': ' . $detail);

            throw new \App\Core\Exceptions\Exception(
                "Failed rendering view '{$filename}': " . $e->getMessage(),
                0,
                $e
            );
        } catch (Throwable $e) {
            $detail = substr(str_replace(["\r", "\n"], ' ', $e->getMessage()), 0, 500);

            try {
                Log::error('view render failed', ['view' => substr($filename, 0, 200), 'error' => $detail]);
            } catch (\Throwable) {
            }

            error_log('[Roolith Controller] Failed rendering view \'' . $filename . '\': ' . $detail);

            throw new \App\Core\Exceptions\Exception(
                "Failed rendering view '{$filename}': " . $e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * Build a JSON envelope response with correct headers and status.
     *
     * @param mixed $payload Envelope payload data.
     * @param string $status Envelope status (success or error).
     * @param int $code HTTP status code.
     * @param string $message Human-readable message.
     * @return \App\Core\Response JSON response.
     */
    protected function json(mixed $payload, string $status = "success", int $code = 200, string $message = ""): \App\Core\Response
    {
        return \App\Core\ApiResponseTransformer::json($payload, $status, $code, $message);
    }
}
