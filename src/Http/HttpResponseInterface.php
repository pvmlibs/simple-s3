<?php

declare(strict_types=1);

namespace Pvmlibs\SimpleS3\Http;

interface HttpResponseInterface
{
    /**
     * Request processing result. Always check it in sync mode before proceeding with response.
     */
    public function success(): ?bool;

    /**
     * Returns request response if success (when not streamed).
     * When request failed, contains error message.
     */
    public function getResponse(): string;

    /**
     * Indicates whether the success response content is in getResponse() or in file pointed in getResponseFilePath()).
     */
    public function isStream(): bool;

    /**
     * @return array<string, string>
     */
    public function getResponseHeaders(): array;

    /**
     * If success and in stream mode, returns full path to file with response.
     */
    public function getResponseFilePath(): string;

    /**
     * @return resource|null
     */
    public function getResponseResource(): mixed;

    public function getContentType(): string;
    public function getHttpCode(): int;
}
