<?php

declare(strict_types=1);

namespace Pvmlibs\SimpleS3;

use Pvmlibs\SimpleS3\Http\HttpClient;
use Pvmlibs\SimpleS3\Http\HttpPromise;
use Pvmlibs\SimpleS3\Http\HttpResponse;
use Pvmlibs\SimpleS3\Http\HttpResponseInterface;

class S3Client
{
    private HttpClient $client;
    /**
     * @var array<string, string>
     */
    private array $headers = [];
    private HttpResponseInterface $lastSyncHttpResponse;

    public function __construct(
        private string $domain,
        private string $accessKeyId,
        private string $accessKeySecret,
        private string $bucket,
        private string $zone = 'auto',
        bool $tls = true,
    ) {
        if ($this->bucket !== '') {
            $this->domain = $this->bucket . '.' . $this->domain;
        }
        $this->client = new HttpClient($tls);
        $this->lastSyncHttpResponse = new HttpResponse();
    }

    /**
     * Add custom headers for request.
     *
     * @param array<string, string> $headers
     */
    public function setHeaders(array $headers): self
    {
        $this->headers = $headers;

        return $this;
    }

    public function getDomain(): string
    {
        return $this->domain;
    }

    /**
     * @param string|resource $localFile Resource file or source full file name with path
     */
    public function putObject(string $bucketPath, mixed $localFile, string $contentType = ''): HttpResponseInterface
    {
        return $this->await($this->putObjectAsync(bucketPath: $bucketPath, localFile: $localFile, contentType: $contentType));
    }

    /**
     * @param string|resource $localFile Resource file or source full file name with path
     */
    public function putObjectAsync(string $bucketPath, mixed $localFile, string $contentType = ''): HttpPromise
    {
        $promise = new HttpPromise(
            action: 'PUT',
            path: $bucketPath,
            domain: $this->domain,
            headers: $this->headers,
            uploadFile: $localFile,
        );
        $s3Request = S3Request::fromPromise(promise: $promise, zone: $this->zone)
            ->setFileHash($localFile)
            ->setContentType($localFile, $contentType)
            ->sign($this->accessKeyId, $this->accessKeySecret);

        return $this->client->asyncRequest(promise: $promise->setHeaders(headers: $s3Request->getHeaders()));
    }

    public function putObjectFromBuffer(string $bucketPath, string $data, string $contentType): HttpResponseInterface
    {
        return $this->await($this->putObjectFromBufferAsync(bucketPath: $bucketPath, data: $data, contentType: $contentType));
    }

    public function putObjectFromBufferAsync(string $bucketPath, string $data, string $contentType): HttpPromise
    {
        $promise = new HttpPromise(
            action: 'PUT',
            path: $bucketPath,
            domain: $this->domain,
            headers: $this->headers,
            uploadData: $data,
        );
        $s3Request = S3Request::fromPromise(promise: $promise, zone: $this->zone)
            ->setDataHash($data)
            ->setContentType(null, $contentType)
            ->sign($this->accessKeyId, $this->accessKeySecret);

        return $this->client->asyncRequest(promise: $promise->setHeaders(headers: $s3Request->getHeaders()));
    }

    public function deleteObject(string $bucketPath): HttpResponseInterface
    {
        return $this->await($this->deleteObjectAsync(bucketPath: $bucketPath));
    }

    public function deleteObjectAsync(string $bucketPath): HttpPromise
    {
        $promise = new HttpPromise(
            action: 'DELETE',
            path: $bucketPath,
            domain: $this->domain,
            headers: $this->headers,
        );
        $s3Request = S3Request::fromPromise(promise: $promise, zone: $this->zone)
            ->sign($this->accessKeyId, $this->accessKeySecret);

        return $this->client->asyncRequest(promise: $promise->setHeaders(headers: $s3Request->getHeaders()));
    }

    public function headObject(string $bucketPath): HttpResponseInterface
    {
        return $this->await($this->headObjectAsync(bucketPath: $bucketPath));
    }

    public function headObjectAsync(string $bucketPath): HttpPromise
    {
        $promise = new HttpPromise(
            action: 'HEAD',
            path: $bucketPath,
            domain: $this->domain,
            headers: $this->headers,
        );
        $s3Request = S3Request::fromPromise(promise: $promise, zone: $this->zone)
            ->sign($this->accessKeyId, $this->accessKeySecret);

        return $this->client->asyncRequest(promise: $promise->setHeaders(headers: $s3Request->getHeaders()));
    }

    public function customAction(HttpPromise $promise): HttpResponseInterface
    {
        return $this->await($this->customActionAsync($promise));
    }

    public function customActionAsync(HttpPromise $promise): HttpPromise
    {
        $headers = \array_replace_recursive(
            $this->headers,
            $promise->getHeaders(),
        );

        $s3Request = S3Request::fromPromise(promise: $promise->setHeaders($headers), zone: $this->zone);
        if ($promise->uploadData !== null) {
            $s3Request->setDataHash($promise->uploadData);
        } elseif ($promise->uploadFile !== null) {
            $s3Request->setFileHash($promise->uploadFile);
        }
        $s3Request->sign($this->accessKeyId, $this->accessKeySecret);

        return $this->client->asyncRequest(promise: $promise->setHeaders(headers: $s3Request->getHeaders()));
    }

    public function getObject(string $bucketPath, bool $stream = true, ?string $customStreamFile = null): HttpResponseInterface
    {
        return $this->await($this->getObjectAsync(bucketPath: $bucketPath, stream: $stream, customStreamFile: $customStreamFile));
    }

    public function getObjectAsync(string $bucketPath, bool $stream = true, ?string $customStreamFile = null): HttpPromise
    {
        $promise = new HttpPromise(
            action: 'GET',
            path: $bucketPath,
            domain: $this->domain,
            headers: $this->headers,
            stream: $stream,
            streamToFile: $customStreamFile,
        );
        $s3Request = S3Request::fromPromise(promise: $promise, zone: $this->zone)
            ->sign($this->accessKeyId, $this->accessKeySecret);

        return $this->client->asyncRequest(promise: $promise->setHeaders(headers: $s3Request->getHeaders()));
    }

    public function waitForRequests(): void
    {
        $this->client->wait();
    }

    public function await(HttpPromise $request): HttpResponseInterface
    {
        $fn = function (HttpResponseInterface $HttpResponseInterface, array $customData): void {
            $this->lastSyncHttpResponse = $HttpResponseInterface;
        };

        $request->then($fn)->catch($fn);
        $this->waitForRequests();

        return $this->lastSyncHttpResponse;
    }
}
