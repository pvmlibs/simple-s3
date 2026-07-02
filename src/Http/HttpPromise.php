<?php

declare(strict_types=1);

namespace Pvmlibs\SimpleS3\Http;

class HttpPromise
{
    /**
     * @var \Closure(HttpResponseInterface, array<mixed>): void|null
     */
    private ?\Closure $successFn = null;

    /**
     * @var \Closure(HttpResponseInterface, array<mixed>): void|null
     */
    private ?\Closure $failFn = null;

    private bool $done = false;

    /**
     * @var array<mixed>
     */
    private array $customData = [];

    /**
     * @param non-empty-string                $action
     * @param array<string, string>           $headers
     * @param array<string, string|int|float> $query
     * @param string|resource|null            $uploadFile
     */
    public function __construct(
        public readonly string $action = 'GET',
        public readonly string $path = '',
        public readonly string $domain = '',
        public readonly array $query = [],
        private array $headers = [],
        public readonly bool $stream = false,
        public readonly mixed $uploadFile = null,
        public readonly ?string $uploadData = null,
        public readonly ?string $streamToFile = null,
    ) {
    }

    /**
     * @param \Closure(HttpResponseInterface, array<mixed>): void $success
     *
     * @return $this
     */
    public function then(\Closure $success): self
    {
        $this->successFn = $success;

        return $this;
    }

    /**
     * @param \Closure(HttpResponseInterface, array<mixed>): void $fail
     *
     * @return $this
     */
    public function catch(\Closure $fail): self
    {
        $this->failFn = $fail;

        return $this;
    }

    public function isDone(): bool
    {
        return $this->done;
    }

    /**
     * @param array<mixed> $customData
     *
     * @return $this
     */
    public function setCustomData(array $customData): self
    {
        $this->customData = $customData;

        return $this;
    }

    public function resolve(HttpResponse $httpResponse): void
    {
        $httpResponse->setStatus(true);
        $this->done = true;

        if ($this->successFn === null) {
            return;
        }

        ($this->successFn)($httpResponse, $this->customData);
    }

    public function reject(HttpResponse $httpResponse): void
    {
        $httpResponse->setStatus(false);
        $this->done = true;

        if ($this->failFn === null) {
            return;
        }

        ($this->failFn)($httpResponse, $this->customData);
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * @param array<string, string> $headers
     */
    public function setHeaders(array $headers): self
    {
        $this->headers = $headers;

        return $this;
    }
}
