<?php

declare(strict_types=1);

namespace Pvmlibs\SimpleS3\Http;

class HttpResponse implements HttpResponseInterface
{
    private string $responseFilePath = '';

    /** @var resource|null */
    private mixed $responseResource = null;

    /**
     * @var array<string, string>
     */
    private array $responseHeaders = [];
    private string $contentType = '';
    private bool $cancelResponse = false;
    private bool $status = false;
    private string $response = '';
    private int $httpCode = 0;

    public function __construct(
        private bool $stream = false,
        ?string $streamToFile = null,
    ) {
        if ($this->stream) {
            if ($streamToFile !== null) {
                $resource = \fopen($streamToFile, 'wb');
            } else {
                $resource = \tmpfile();
            }

            if ($resource === false) {
                throw new \Exception('Failed to open stream');
            }
            $this->responseResource = $resource;

            $metaData = \stream_get_meta_data($this->responseResource);
            if (\key_exists('uri', $metaData) === false) {
                throw new \Exception('Cant write stream to file');
            }

            $this->responseFilePath = $metaData['uri'];
        }
    }

    public function __destruct()
    {
        if (\is_resource($this->responseResource)) {
            \fclose($this->responseResource);
        }
    }

    public function success(): bool
    {
        return $this->status;
    }

    public function setStatus(bool $status): void
    {
        $this->status = $status;
    }

    public function getResponse(): string
    {
        return $this->response;
    }

    public function isStream(): bool
    {
        return $this->stream;
    }

    public function getResponseHeaders(): array
    {
        return $this->responseHeaders;
    }

    public function getResponseFilePath(): string
    {
        return $this->responseFilePath;
    }

    public function getContentType(): string
    {
        return $this->contentType;
    }

    public function setContentType(string $contentType): void
    {
        $this->contentType = $contentType;
    }

    public function finishStream(): void
    {
        if (\is_resource($this->responseResource)) {
            \fflush($this->responseResource);
            \rewind($this->responseResource);
        }
    }

    public function closeStream(bool $removeFile = false): void
    {
        if (\is_resource($this->responseResource)) {
            \fclose($this->responseResource);
            $this->responseResource = null;

            if ($removeFile === true) {
                @\unlink($this->responseFilePath);
            }
        }
    }

    public function setError(string $message): void
    {
        if ($this->cancelResponse || $this->response === '') {
            $this->response = $message;
        }
        $this->closeStream(true);
    }

    public function curlWriteFunction(\CurlHandle $ch, string $data): int
    {
        $statusCode = \curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if (\curl_errno($ch) !== 0 || $statusCode >= 300) {
            $this->response = $data;

            return \strlen($data);
        }

        if (\is_resource($this->responseResource)) {
            if (($strlen = \fwrite($this->responseResource, $data)) === false) {
                $this->cancelResponse = true;

                return 0;
            }

            return $strlen;
        }

        $this->response .= $data;

        return \strlen($data);

    }

    public function curlHeaderFunction(\CurlHandle $ch, string $data): int
    {
        $header = \explode(':', $data);

        if (\count($header) === 2) {
            [$key, $value] = $header;
            $this->responseHeaders[$key] = \trim($value);
        }

        return \strlen($data);
    }

    public function getResponseResource(): mixed
    {
        return $this->responseResource;
    }

    public function getHttpCode(): int
    {
        return $this->httpCode;
    }

    public function setHttpCode(int $code): void
    {
        $this->httpCode = $code;
    }
}
