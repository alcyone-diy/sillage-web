<?php
namespace App\Utils;

/**
 * Reads the PHP error log for the admin page, so a failure on the server can be seen
 * without SSH access.
 *
 * The log path always comes from the server configuration (the `error_log` ini setting),
 * never from a request parameter. Only the end of the file is read: the file is never
 * rotated, so it can grow large, and the newest entries are the useful ones.
 */
class ErrorLogReader {
    /** Bytes read from the end of the file; enough for dozens of entries, cheap on any size. */
    public const WINDOW_BYTES = 262144;
    public const MAX_ENTRIES = 50;
    /** A single entry (e.g. a stack trace) is cut here so one runaway message cannot flood the page. */
    public const MAX_ENTRY_CHARS = 4000;

    /**
     * Start of a PHP log entry: "[09-Dec-2026 23:18:00 Europe/Paris] message". Continuation
     * lines (stack traces, multi-line messages) do not match and belong to the entry above.
     */
    private const ENTRY_START = '/^\[(\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2}[^\]]*)\] ?(.*)$/';

    /**
     * Turns the `error_log` ini value into a file path, or null when errors do not go to a
     * readable file. A relative value is resolved against $baseDir, which is where PHP writes
     * it for web requests (the directory of the front controller, i.e. public/).
     */
    public static function resolvePath(string $iniValue, string $baseDir): ?string {
        $iniValue = trim($iniValue);
        // Empty = the server's own log (Apache/stderr), "syslog" = system logger: no file for us.
        // Fall back to the usual shared-hosting location so an unconfigured install still works.
        if ($iniValue === '' || strtolower($iniValue) === 'syslog') {
            $iniValue = 'error_log';
        }
        $path = (str_starts_with($iniValue, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $iniValue))
            ? $iniValue
            : rtrim($baseDir, '/') . '/' . $iniValue;
        return is_file($path) && is_readable($path) ? $path : null;
    }

    /** The log file the running PHP writes to, if any. */
    public static function currentPath(): ?string {
        return self::resolvePath((string)ini_get('error_log'), PUBLIC_PATH);
    }

    /**
     * @return array{entries: list<array{time: ?string, message: string}>, size: int, mtime: int, truncated: bool}
     *         Entries are newest first. `truncated` is true when older entries were not read.
     */
    public static function read(string $path, int $maxEntries = self::MAX_ENTRIES, int $windowBytes = self::WINDOW_BYTES): array {
        $size = (int)filesize($path);
        $mtime = (int)filemtime($path);
        $empty = ['entries' => [], 'size' => $size, 'mtime' => $mtime, 'truncated' => false];
        if ($size === 0) {
            return $empty;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return $empty;
        }
        $offset = max(0, $size - $windowBytes);
        fseek($handle, $offset);
        $chunk = (string)stream_get_contents($handle);
        fclose($handle);

        // Make the entry list safe to show whatever the file holds (binary junk, bad UTF-8)
        $chunk = mb_convert_encoding($chunk, 'UTF-8', 'UTF-8');
        $lines = preg_split('/\r\n|\n|\r/', $chunk) ?: [];

        $entries = [];
        $current = null;
        $skippedPartialStart = false;
        foreach ($lines as $i => $line) {
            if (preg_match(self::ENTRY_START, $line, $m)) {
                if ($current !== null) {
                    $entries[] = $current;
                }
                $current = ['time' => $m[1], 'message' => $m[2]];
            } elseif ($current !== null) {
                $current['message'] .= "\n" . $line;
            } elseif ($offset > 0) {
                // The window starts in the middle of an older entry: its beginning is missing,
                // so showing the tail alone would be misleading.
                $skippedPartialStart = true;
            } elseif ($line !== '') {
                // Whole file read and it does not start with a timestamp: keep the text as is
                $current = ['time' => null, 'message' => $line];
            }
        }
        if ($current !== null) {
            $entries[] = $current;
        }

        foreach ($entries as &$entry) {
            $entry['message'] = rtrim($entry['message']);
            if (mb_strlen($entry['message']) > self::MAX_ENTRY_CHARS) {
                $entry['message'] = mb_substr($entry['message'], 0, self::MAX_ENTRY_CHARS) . "\n[…]";
            }
        }
        unset($entry);

        $entries = array_reverse($entries);
        $truncated = $offset > 0 || $skippedPartialStart || count($entries) > $maxEntries;

        return [
            'entries' => array_slice($entries, 0, $maxEntries),
            'size' => $size,
            'mtime' => $mtime,
            'truncated' => $truncated,
        ];
    }

    /**
     * Empties the log in place (keeps the file and its permissions, unlike delete + recreate,
     * and keeps working for a PHP process that holds the file open in append mode).
     */
    public static function clear(string $path): bool {
        return is_writable($path) && file_put_contents($path, '', LOCK_EX) !== false;
    }

    /** Marker file whose modification time is "the admin last looked at the log". */
    private static function seenPath(): string {
        return DATA_PATH . '/error_log_seen';
    }

    /** Records that an admin has just looked at the log. */
    public static function markSeen(): void {
        $path = self::seenPath();
        if (is_dir(DATA_PATH) && is_writable(DATA_PATH)) {
            file_put_contents($path, '');
            clearstatcache(true, $path);
        }
    }

    /**
     * True when the log holds something written after the last visit to the admin section.
     * Cheap (two stat calls) because the layout calls it on every page for admins.
     */
    public static function hasUnseen(?string $logPath): bool {
        if ($logPath === null) {
            return false;
        }
        clearstatcache();
        if ((int)filesize($logPath) === 0) {
            return false;
        }
        $seen = self::seenPath();
        // Strict ">" on purpose: with ">=" an error logged in the same second as the visit
        // would stay flagged forever (nothing updates the marker until the next visit). The
        // price is that an error landing in that very second goes unflagged: negligible.
        return !is_file($seen) || filemtime($logPath) > filemtime($seen);
    }
}
