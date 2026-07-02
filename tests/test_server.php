<?php

declare(strict_types=1);

/**
 * Local S3 server just for testing purposes.
 */
$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url(substr($_SERVER['REQUEST_URI'], 1), PHP_URL_PATH);
$query = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
$bucket = \getenv('S3_BUCKET');

switch ($uri) {
    case '':
        switch ($method) {
            case 'GET': // getList
                header('Content-Type: application/xml');
                echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?><ListBucketResult xmlns=\"http://s3.amazonaws.com/doc/2006-03-01/\"><Name>{$bucket}</Name><IsTruncated>false</IsTruncated><Prefix></Prefix><Marker></Marker><MaxKeys>1000</MaxKeys></ListBucketResult>";
                break;
        }
        break;
    default:
        switch ($method) {
            case 'HEAD': // getObjectInfo
                if (file_exists('/tmp/' . $uri)) {
                    header('Content-Length: ' . (int) \filesize('/tmp/' . $uri));
                    header('Content-Type: text/plain');
                } else {
                    header('HTTP/1.1 404 OK');
                }
                break;
            case 'PUT': // putObject
                file_put_contents('/tmp/' . $uri, file_get_contents('php://input'));
                header('HTTP/1.1 200 OK');
                echo '';
                break;
            case 'GET': // getObject
                if (file_exists('/tmp/' . $uri)) {
                    header('HTTP/1.1 200 OK');
                    header('Content-Type: text/plain');
                    header('Content-Disposition: inline;"');
                    header('Content-Length: ' . (int) \filesize('/tmp/' . $uri));
                    readfile('/tmp/' . $uri);
                } else {
                    header('HTTP/1.1 404 OK');
                }
                break;
            case 'DELETE': // deleteObject
                header('HTTP/1.1 204 OK');
                unlink('/tmp/' . $uri);
                break;
        }
}
