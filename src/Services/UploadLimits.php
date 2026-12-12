<?php
namespace App\Services;

/**
 * What one upload may contain: the application's own caps, lowered to whatever the server
 * accepts (PHP `upload_max_filesize`, `max_file_uploads`, `post_max_size`).
 *
 * The server settings matter because PHP enforces them silently: extra files are simply
 * missing from $_FILES, and a body over `post_max_size` arrives with $_POST and $_FILES
 * both empty. The form therefore announces and checks the effective limits, so the site
 * never promises more than the server takes.
 */
class UploadLimits {
    /** Room left under post_max_size for the other form fields and the multipart framing. */
    private const FORM_OVERHEAD_BYTES = 1024 * 1024;

    /**
     * Reads a php.ini size ("32M", "1G", "512K", "1048576"). 0 means "no limit" for
     * post_max_size; anything not positive is returned as 0.
     */
    public static function parseBytes(string $value): int {
        $value = trim($value);
        $number = (int)$value;
        if ($number <= 0) {
            return 0;
        }
        return match (strtoupper(substr($value, -1))) {
            'G' => $number * 1024 * 1024 * 1024,
            'M' => $number * 1024 * 1024,
            'K' => $number * 1024,
            default => $number,
        };
    }

    /**
     * @return array{files: int, file_bytes: int, total_bytes: int}
     */
    public static function compute(string $uploadMaxFilesize, string $maxFileUploads, string $postMaxSize): array {
        $files = GpxTrackService::MAX_FILES_PER_UPLOAD;
        $fileBytes = GpxTrackService::MAX_FILE_SIZE_BYTES;
        $totalBytes = GpxTrackService::MAX_TOTAL_UPLOAD_BYTES;

        $serverFiles = (int)$maxFileUploads;
        if ($serverFiles > 0) {
            $files = min($files, $serverFiles);
        }
        $serverFileBytes = self::parseBytes($uploadMaxFilesize);
        if ($serverFileBytes > 0) {
            $fileBytes = min($fileBytes, $serverFileBytes);
        }
        $serverPostBytes = self::parseBytes($postMaxSize);
        if ($serverPostBytes > 0) {
            $totalBytes = min($totalBytes, max(0, $serverPostBytes - self::FORM_OVERHEAD_BYTES));
        }

        return ['files' => $files, 'file_bytes' => min($fileBytes, $totalBytes), 'total_bytes' => $totalBytes];
    }

    /** @return array{files: int, file_bytes: int, total_bytes: int} */
    public static function current(): array {
        return self::compute(
            (string)ini_get('upload_max_filesize'),
            (string)ini_get('max_file_uploads'),
            (string)ini_get('post_max_size')
        );
    }

    /** "20", "100", "1.5": megabytes for display, rounded down so a limit is never overstated. */
    public static function formatMegabytes(int $bytes): string {
        $tenths = floor($bytes / (1024 * 1024) * 10) / 10;
        return rtrim(rtrim(number_format($tenths, 1, '.', ''), '0'), '.');
    }

    /** True when PHP has thrown the request body away because it exceeds post_max_size. */
    public static function isRequestTooLarge(string $method, mixed $contentLength, string $postMaxSize): bool {
        $limit = self::parseBytes($postMaxSize);
        return $limit > 0
            && in_array($method, ['POST', 'PUT', 'PATCH'], true)
            && is_numeric($contentLength)
            && (int)$contentLength > $limit;
    }

    /**
     * Router middleware, to be registered before the CSRF one: an oversized body has lost its
     * CSRF token along with everything else, so the user would otherwise be told their session
     * token is invalid. Nothing is processed here, so skipping the token check is safe.
     */
    public static function middleware(): callable {
        return function (string $path, string $method): bool {
            if (!self::isRequestTooLarge($method, $_SERVER['CONTENT_LENGTH'] ?? null, (string)ini_get('post_max_size'))) {
                return true;
            }

            http_response_code(413);
            if (str_starts_with($path, 'api/')) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Upload exceeds maximum allowed size']);
                return false;
            }
            require SRC_PATH . '/Views/413.php';
            return false;
        };
    }
}
