<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use Pvmlibs\SimpleS3\Http\HttpPromise;
use Pvmlibs\SimpleS3\Http\HttpResponse;
use Pvmlibs\SimpleS3\Http\HttpResponseInterface;
use Pvmlibs\SimpleS3\S3Client;

/**
 * @internal
 */
final class S3ClientTest extends TestCase
{
    private static S3Client $client;

    public const TEST_FILENAME = '/tmp/test.txt';

    public function __construct(string $name)
    {
        parent::__construct($name);

        self::$client = new S3Client(
            domain: (string) \getenv('S3_ENDPOINT'),
            accessKeyId: (string) \getenv('S3_ACCESS_KEY'),
            accessKeySecret: (string) \getenv('S3_SECRET_KEY'),
            bucket: (string) \getenv('S3_BUCKET'),
            zone: (string) \getenv('S3_ZONE'),
            tls: \filter_var(\getenv('S3_TLS'), FILTER_VALIDATE_BOOLEAN),
        );

        \file_put_contents(self::TEST_FILENAME, 'test content');
    }

    public function testPromise(): void
    {
        $promise = new HttpPromise();
        $this::assertFalse($promise->isDone());
        $promise->resolve(new HttpResponse());
        $this::assertTrue($promise->isDone());

        $promise = new HttpPromise();
        $this::assertFalse($promise->isDone());
        $promise->reject(new HttpResponse());
        $this::assertTrue($promise->isDone());
    }

    public function testHttpStreamResponse(): void
    {
        $f = '/tmp/test';
        $response = new HttpResponse(stream: true, streamToFile: $f);
        $this::assertTrue($response->isStream());
        $this::assertIsResource($response->getResponseResource());
        $this::assertSame($f, $response->getResponseFilePath());
        $response->closeStream(true);
        $this::assertFileDoesNotExist($f);
    }

    public function testCustomAction(): void
    {
        self::$client->setHeaders(['foo1' => 'bar1']);

        $asyncResponse = new HttpResponse();
        $customData = ['aaa' => 'bbb'];
        $customDataAsync = [];

        $promise = (new HttpPromise(
            action: 'GET',
            path: '',
            domain: self::$client->getDomain(),
            query: ['list-type' => 2],
            headers: ['foo2' => 'bar2'],
        ))
            ->setCustomData($customData)
            ->then(function (HttpResponseInterface $response, array $data) use (&$asyncResponse, &$customDataAsync): void {
                $asyncResponse = $response;
                $customDataAsync = $data;
            })->catch(function (HttpResponseInterface $response, array $data): void {
                $this::fail('It should succeed');
            });
        self::$client->customActionAsync($promise);
        self::$client->waitForRequests();

        $headersIntersect = \array_intersect_assoc(['foo1' => 'bar1', 'foo2' => 'bar2'], $promise->getHeaders());
        $this::assertSame($headersIntersect, ['foo1' => 'bar1', 'foo2' => 'bar2']);

        $this::assertTrue($asyncResponse->success());
        $this::assertNotEmpty($asyncResponse->getResponse());
        $this::assertSame($customData, $customDataAsync);
        $this::assertTrue($asyncResponse->getContentType() === 'application/xml');

        // test sync version
        $response = self::$client->customAction(new HttpPromise(
            action: 'GET',
            path: '',
            domain: self::$client->getDomain(),
            query: ['list-type' => 2],
            headers: ['foo2' => 'bar2'],
        ));

        $this::assertTrue($response->success());
        $this::assertNotEmpty($response->getResponse());
        $this::assertTrue($response->getContentType() === 'application/xml');
    }

    public function testPutObjectFromBuffer(): void
    {
        $data = 'foo';
        $response = self::$client->putObjectFromBuffer('test.txt', $data, 'text/plain');
        $this::assertTrue($response->success());

        $asyncResponse = new HttpResponse();

        self::$client->putObjectFromBufferAsync('test-a.txt', $data, 'text/plain')
            ->then(function (HttpResponseInterface $response, array $data) use (&$asyncResponse): void {
                $asyncResponse = $response;
            })->catch(function (HttpResponseInterface $response, array $data): void {
                $this::fail('It should succeed');
            });
        self::$client->waitForRequests();

        $this::assertTrue($asyncResponse->success());
    }

    public function testPutObjectFromFileName(): void
    {
        $this->putObject(self::TEST_FILENAME);
    }

    public function testPutObjectFromFileResource(): void
    {
        ($f = \fopen(self::TEST_FILENAME, 'r')) !== false || throw new \Exception('File not found');
        $this->putObject($f);
        \fclose($f);
    }

    public function testGetObjectStreamDefaultFile(): void
    {
        $this->streamToFile(null);
    }

    public function testGetObjectStreamCustomFile(): void
    {
        $this->streamToFile('/tmp/test-stream.txt');
    }

    public function testGetObjectNoStream(): void
    {
        $response = self::$client->getObject('test.txt', false);
        $this::assertTrue($response->success());
        $this::assertStringStartsWith('text/plain', $response->getContentType());
        $headers = $response->getResponseHeaders();
        $this::assertEquals($headers['Content-Length'], \filesize(self::TEST_FILENAME));
        $this::assertEquals(\file_get_contents(self::TEST_FILENAME), $response->getResponse());

        $asyncResponse = new HttpResponse();

        self::$client->getObjectAsync('test-a.txt', false)
            ->then(function (HttpResponseInterface $response, array $data) use (&$asyncResponse): void {
                $asyncResponse = $response;
            })->catch(function (HttpResponseInterface $response, array $data): void {
                $this::fail('It should succeed');
            });
        self::$client->waitForRequests();

        $this::assertFalse($asyncResponse->isStream());
        $this::assertTrue($asyncResponse->success());
        $this::assertStringStartsWith('text/plain', $asyncResponse->getContentType());
        $this::assertEquals($asyncResponse->getResponseHeaders()['Content-Length'], \filesize(self::TEST_FILENAME));
        $this::assertEquals(\file_get_contents(self::TEST_FILENAME), $asyncResponse->getResponse());
    }

    public function testHeadObject(): void
    {
        $response = self::$client->headObject('test.txt');
        $this::assertTrue($response->success());
        $this::assertSame(200, $response->getHttpCode());
        $this::assertSame(\filesize(self::TEST_FILENAME), (int) $response->getResponseHeaders()['Content-Length']);

        $asyncResponse = new HttpResponse();

        self::$client->headObjectAsync('test-a.txt')
            ->then(function (HttpResponseInterface $response, array $data) use (&$asyncResponse): void {
                $asyncResponse = $response;
            })->catch(function (HttpResponseInterface $response, array $data): void {
                $this::fail('It should succeed');
            });
        self::$client->waitForRequests();

        $this::assertTrue($asyncResponse->success());
        $this::assertSame(200, $asyncResponse->getHttpCode());
        $this::assertSame(\filesize(self::TEST_FILENAME), (int) $response->getResponseHeaders()['Content-Length']);
    }

    public function testDeleteObject(): void
    {
        $response = self::$client->deleteObject('test.txt');
        $this::assertTrue($response->success());
        $this::assertSame(204, $response->getHttpCode());

        $asyncResponse = new HttpResponse();

        self::$client->deleteObjectAsync('test-a.txt')
            ->then(function (HttpResponseInterface $response, array $data) use (&$asyncResponse): void {
                $asyncResponse = $response;
            })->catch(function (HttpResponseInterface $response, array $data): void {
                $this::fail('It should succeed');
            });
        self::$client->waitForRequests();

        $this::assertTrue($asyncResponse->success());
        $this::assertSame(204, $asyncResponse->getHttpCode());
    }

    public function testBadRequest(): void
    {
        $response = self::$client->headObject('xxxx');
        $this::assertFalse($response->success());
        $this::assertSame(404, $response->getHttpCode());

        $asyncResponse = new HttpResponse();
        $customData = ['aaa' => 'bbb'];
        $customDataAsync = [];

        self::$client->headObjectAsync('xxxx')
            ->then(function (HttpResponseInterface $response, array $data): void {
                $this::fail('It should not succeed');
            })
            ->catch(function (HttpResponseInterface $response, array $data) use (&$asyncResponse, &$customData): void {
                $asyncResponse = $response;
                $customData = $data;
            });
        self::$client->waitForRequests();

        $this::assertFalse($asyncResponse->success());
        $this::assertSame(404, $asyncResponse->getHttpCode());
        $this::assertSame($customData, $customDataAsync);
    }

    public function testBadDomain(): void
    {
        $client = new S3Client(
            domain: 'xxxxxx',
            accessKeyId: (string) \getenv('S3_ACCESS_KEY'),
            accessKeySecret: (string) \getenv('S3_SECRET_KEY'),
            bucket: (string) \getenv('S3_BUCKET'),
            zone: (string) \getenv('S3_ZONE'),
            tls: \filter_var(\getenv('S3_TLS'), FILTER_VALIDATE_BOOLEAN),
        );
        $response = $client->getObject('');
        $this::assertFalse($response->success());
    }

    private function putObject(mixed $file): void
    {
        $response = self::$client->putObject('test.txt', $file);
        $this::assertTrue($response->success());
        $asyncResponse = new HttpResponse();

        self::$client->putObjectAsync('test-a.txt', $file)
            ->then(function (HttpResponseInterface $response, array $data) use (&$asyncResponse): void {
                $asyncResponse = $response;
            })->catch(function (HttpResponseInterface $response, array $data): void {
                $this::fail('It should succeed');
            });
        self::$client->waitForRequests();

        $this::assertTrue($asyncResponse->success());
    }

    private function streamToFile(?string $file): void
    {
        $response = self::$client->getObject('test.txt', true, $file);
        $this::assertTrue($response->success());
        $this::assertStringStartsWith('text/plain', $response->getContentType());
        $this::assertEquals($response->getResponseHeaders()['Content-Length'], \filesize(self::TEST_FILENAME));
        $this::assertEquals(\file_get_contents(self::TEST_FILENAME), \file_get_contents($response->getResponseFilePath()));
        $this::assertIsResource($response->getResponseResource());
        \unlink($response->getResponseFilePath());

        $asyncResponse = new HttpResponse();

        self::$client->getObjectAsync('test-a.txt', true, $file)
            ->then(function (HttpResponseInterface $response, array $data) use (&$asyncResponse): void {
                $asyncResponse = $response;
            })->catch(function (HttpResponseInterface $response, array $data): void {
                $this::fail('It should succeed');
            });
        self::$client->waitForRequests();

        $this::assertTrue($asyncResponse->isStream());
        $this::assertTrue($asyncResponse->success());
        $this::assertStringStartsWith('text/plain', $asyncResponse->getContentType());
        $this::assertEquals($asyncResponse->getResponseHeaders()['Content-Length'], \filesize(self::TEST_FILENAME));
        $this::assertEquals(\file_get_contents(self::TEST_FILENAME), \file_get_contents($asyncResponse->getResponseFilePath()));
        $this::assertIsResource($asyncResponse->getResponseResource());
        \unlink($asyncResponse->getResponseFilePath());
    }
}
