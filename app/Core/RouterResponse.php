<?php
namespace App\Core;

use Roolith\Route\Response as VendorResponse;

/**
 * Vendor router response that understands App\Core\Response values.
 */
class RouterResponse extends VendorResponse
{
    /**
     * Show response body, unwrapping App responses.
     *
     * @param mixed $content Controller return value or App response.
     * @return static Self for chaining.
     */
    public function body(mixed $content = ''): static
    {
        if ($content instanceof Response) {
            $this->setStatusCode($content->status());

            foreach ($content->headers() as $name => $value) {
                if (!headers_sent()) {
                    header((string) $name . ': ' . (string) $value);
                }
            }

            $this->markContentTypeWhenPresent($content);

            if ($content->streamFilePath() !== null) {
                $content->emitStream();
                $this->lastOutput = '';

                return $this;
            }

            $output = $content->body();
            echo $output;
            $this->lastOutput = $output;

            return $this;
        }

        return parent::body($content);
    }

    /**
     * Render response body without echoing, unwrapping App responses.
     * Streamed file responses are emitted only via body()/send() and return an empty string here.
     *
     * @param mixed $content Controller return value or App response.
     * @return string Rendered body string.
     */
    public function renderBody(mixed $content = ''): string
    {
        if ($content instanceof Response) {
            $this->setStatusCode($content->status());

            foreach ($content->headers() as $name => $value) {
                if (!headers_sent()) {
                    header((string) $name . ': ' . (string) $value);
                }
            }

            $this->markContentTypeWhenPresent($content);

            if ($content->streamFilePath() !== null) {
                $this->lastOutput = '';

                return '';
            }

            $output = $content->body();
            $this->lastOutput = $output;

            return $output;
        }

        return parent::renderBody($content);
    }

    /**
     * Mark the vendor Content-Type flag when the App response carries one.
     *
     * @param Response $response App response to inspect.
     * @return void
     */
    private function markContentTypeWhenPresent(Response $response): void
    {
        if ($response->header('Content-Type') !== null) {
            $this->hasHeaderContentType = true;
        }
    }
}
