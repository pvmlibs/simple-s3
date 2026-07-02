<?php

declare(strict_types=1);

namespace Pvmlibs\SimpleS3\Http;

/**
 * @internal
 */
class HttpClient
{
    /** @var \WeakMap<\CurlHandle, array{HttpPromise, HttpResponse}> */
    private \WeakMap $handlersMap;

    private \CurlMultiHandle $curlMultiHandle;
    private string $protocol;

    public function __construct(
        private bool $tls = false,
    ) {
        $this->handlersMap = new \WeakMap();
        $this->curlMultiHandle = \curl_multi_init();
        $this->protocol = $this->tls ? 'https' : 'http';
    }

    public function __destruct()
    {
        curl_multi_close($this->curlMultiHandle);
    }

    public function asyncRequest(HttpPromise $promise): HttpPromise
    {
        $ch = \curl_init();
        $httpResponse = new HttpResponse(stream: $promise->stream, streamToFile: $promise->streamToFile);

        if ($ch === false) {
            throw new \Exception('Can\'t create curl session');
        }

        $httpHeaders = \array_map(
            fn (string $header, string $value) => "{$header}: {$value}",
            \array_keys($promise->getHeaders()),
            \array_values($promise->getHeaders()),
        );

        $path = \rawurlencode(\trim($promise->path, '/'));
        $query = http_build_query($promise->query);

        $curlOptions = [
            CURLOPT_USERAGENT => 's3-client',
            CURLOPT_URL => "{$this->protocol}://{$promise->domain}/{$path}?{$query}",
            CURLOPT_HTTPHEADER => $httpHeaders,
            CURLOPT_HEADER => false,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_LOW_SPEED_LIMIT => 5,
            CURLOPT_LOW_SPEED_TIME => 5,
            CURLOPT_DNS_CACHE_TIMEOUT => 300,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSL_VERIFYPEER => 1,
            CURLOPT_WRITEFUNCTION => [
                $httpResponse, 'curlWriteFunction',
            ],
            CURLOPT_HEADERFUNCTION => [
                $httpResponse, 'curlHeaderFunction',
            ],
        ];

        if ($promise->uploadFile !== null) {
            if (\is_string($promise->uploadFile)) {
                $f = \fopen($promise->uploadFile, 'r');
                $fsize = \filesize($promise->uploadFile);
            } else {
                $f = $promise->uploadFile;
                \rewind($f);
                $fsize = fstat($promise->uploadFile)['size'] ?? null;
            }

            if (\is_resource($f) === false || \is_int($fsize) === false) {
                throw new \Exception('File is not a valid resource');
            }

            $curlOptions = \array_replace_recursive($curlOptions, [
                CURLOPT_PUT => true,
                CURLOPT_INFILE => $f,
                CURLOPT_INFILESIZE => $fsize,
            ]);
        } elseif ($promise->uploadData !== null) {
            $curlOptions = \array_replace_recursive($curlOptions, [
                CURLOPT_POSTFIELDS => $promise->uploadData,
            ]);
        }

        \curl_setopt_array($ch, $curlOptions);

        switch ($promise->action) {
            case 'GET':
                break;
            case 'HEAD':
                \curl_setopt($ch, CURLOPT_NOBODY, true);
                break;
            default:
                \curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $promise->action);
                break;
        }

        if (\function_exists('curl_share_init_persistent')) {
            \curl_setopt(
                $ch,
                CURLOPT_SHARE,
                \curl_share_init_persistent([CURL_LOCK_DATA_DNS, CURL_LOCK_DATA_CONNECT, CURL_LOCK_DATA_SSL_SESSION]),
            );
        }

        $this->handlersMap[$ch] = [$promise, $httpResponse];
        \curl_multi_add_handle($this->curlMultiHandle, $ch);

        return $promise;
    }

    public function wait(): void
    {
        $running = false;
        do {
            $status = \curl_multi_exec($this->curlMultiHandle, $running);

            if ($status !== CURLM_OK) {
                $this->handlersMap = new \WeakMap();
                throw new \Exception(\curl_multi_strerror(\curl_multi_errno($this->curlMultiHandle)) ?? 'General curl error');
            }

            while (($info = \curl_multi_info_read($this->curlMultiHandle)) !== false) {
                if ($info['msg'] === CURLMSG_DONE) {
                    $handle = $info['handle'];
                    \curl_multi_remove_handle($this->curlMultiHandle, $handle);
                    [$promise, $httpResponse] = $this->handlersMap[$handle];

                    $statusCode = \curl_getinfo($handle, CURLINFO_HTTP_CODE);
                    $errorCode = \curl_errno($handle);
                    $contentType = \curl_getinfo($handle, CURLINFO_CONTENT_TYPE);

                    $httpResponse->setContentType(is_string($contentType) ? $contentType : '');
                    $httpResponse->setHttpCode($statusCode);

                    if ($info['result'] === CURLE_OK && $errorCode === 0 && $statusCode >= 200 && $statusCode <= 299) {
                        $httpResponse->finishStream();
                        $promise->resolve($httpResponse);
                    } else {
                        $httpResponse->setError(\curl_error($handle));
                        $promise->reject($httpResponse);
                    }

                    $this->handlersMap->offsetUnset($handle);
                    unset($this->handlersMap[$handle]);
                }
            }

            if (\curl_multi_select($this->curlMultiHandle) === -1) {
                // in case of error just wait and proceed
                \usleep(1000);
            }

        } while ($running);
    }
}
