<?php

declare(strict_types=1);

namespace Pvmlibs\SimpleS3;

use Pvmlibs\SimpleS3\Http\HttpPromise;

class S3Request
{
    /**
     * @var array<string, string>
     */
    private array $headers;

    /**
     * @param non-empty-string                $action
     * @param array<string, string>           $headers
     * @param array<string, string|int|float> $query
     */
    public function __construct(
        public readonly string $action,
        public readonly string $domain,
        public readonly string $path,
        public readonly array $query = [],
        public readonly string $zone = 'auto',
        array $headers = [],
    ) {
        $this->headers = \array_replace_recursive(
            [
                'x-amz-content-sha256' => \hash('sha256', ''),
                'x-amz-date' => \date('Ymd\THis\Z'), // ISO 8601
                'host' => $this->domain,
                'x-amz-algorithm' => 'AWS4-HMAC-SHA256',
            ],
            $headers,
        );
    }

    public static function fromPromise(HttpPromise $promise, string $zone): self
    {
        return new self(
            action: $promise->action,
            domain: $promise->domain,
            path: $promise->path,
            query: $promise->query,
            zone: $zone,
            headers: $promise->getHeaders(),
        );
    }

    public function setContentType(mixed $file, string $contentType = ''): self
    {
        if ($file === null) {
            $this->headers['content-type'] = $contentType;

            return $this;
        }
        if (\is_resource($file)) {
            $metaData = \stream_get_meta_data($file);
            if (\key_exists('uri', $metaData)) {
                $file = $metaData['uri'];
            } else {
                $this->headers['content-type'] = $contentType;

                return $this;
            }
        }

        static $exts = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
            'png' => 'image/png', 'ico' => 'image/x-icon', 'pdf' => 'application/pdf',
            'tif' => 'image/tiff', 'tiff' => 'image/tiff', 'svg' => 'image/svg+xml',
            'avif' => 'image/avif', 'heif' => 'image/heif', 'jxl' => 'image/jxl',
            'svgz' => 'image/svg+xml', 'swf' => 'application/x-shockwave-flash',
            'zip' => 'application/zip', 'gz' => 'application/x-gzip',
            'tar' => 'application/x-tar', 'bz' => 'application/x-bzip',
            'bz2' => 'application/x-bzip2',  'rar' => 'application/x-rar-compressed',
            'exe' => 'application/x-msdownload', 'msi' => 'application/x-msdownload',
            'cab' => 'application/vnd.ms-cab-compressed', 'txt' => 'text/plain',
            'asc' => 'text/plain', 'htm' => 'text/html', 'html' => 'text/html',
            'css' => 'text/css', 'js' => 'text/javascript',
            'xml' => 'text/xml', 'xsl' => 'application/xsl+xml',
            'ogg' => 'application/ogg', 'mp3' => 'audio/mpeg', 'wav' => 'audio/x-wav',
            'avi' => 'video/x-msvideo', 'mpg' => 'video/mpeg', 'mpeg' => 'video/mpeg',
            'mov' => 'video/quicktime', 'flv' => 'video/x-flv', 'php' => 'text/x-php',
        ];

        $this->headers['content-type'] = $contentType === '' ? ($exts[\pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream') : $contentType;

        return $this;
    }

    public function setDataHash(string $data): self
    {
        $this->headers['x-amz-content-sha256'] = hash('sha256', $data);

        return $this;
    }

    public function setFileHash(mixed $file): self
    {
        if (\is_string($file) === true) {
            $file = \fopen($file, 'r');
            if ($file === false) {
                throw new \Exception('Unable to open file');
            }
        } elseif (\is_resource($file)) {
            \rewind($file);
        }

        $hash = \hash_init('sha256');
        \hash_update_stream($hash, $file);
        $sha256 = \hash_final($hash);

        $this->headers['x-amz-content-sha256'] = $sha256;

        return $this;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function sign(string $accessKey, string $secretKey): self
    {
        $date = \substr($this->headers['x-amz-date'], 0, 8);
        $scope = "{$date}/{$this->zone}/s3/aws4_request";

        \ksort($this->headers, SORT_STRING | SORT_FLAG_CASE);
        $signedHeaders = \implode(';', \array_keys($this->headers));
        $path = \rawurlencode(\trim($this->path, '/'));
        $query = \http_build_query($this->query);

        $canonicalRequest = $this->action . "\n" .
            '/' . $path . "\n" .
            $query . "\n"; // empty query string

        foreach ($this->headers as $k => $v) {
            $canonicalRequest .= \strtolower($k) . ':' . \trim($v) . "\n";
        }

        $canonicalRequest .= "\n" . $signedHeaders . "\n";
        $canonicalRequest .= $this->headers['x-amz-content-sha256'];

        $string_to_sign = "AWS4-HMAC-SHA256\n";
        $string_to_sign .= "{$this->headers['x-amz-date']}\n";
        $string_to_sign .= "{$scope}\n";
        $string_to_sign .= \hash('sha256', $canonicalRequest);

        $dateKey = \hash_hmac('sha256', $date, 'AWS4' . $secretKey, true);
        $dateRegionKey = \hash_hmac('sha256', $this->zone, $dateKey, true);
        $dateRegionServiceKey = \hash_hmac('sha256', 's3', $dateRegionKey, true);
        $signingKey = \hash_hmac('sha256', 'aws4_request', $dateRegionServiceKey, true);

        $signature = \bin2hex(\hash_hmac('sha256', $string_to_sign, $signingKey, true));

        $this->headers['Authorization'] = "AWS4-HMAC-SHA256 Credential={$accessKey}/{$scope},SignedHeaders={$signedHeaders},Signature={$signature}";

        return $this;
    }
}
