<?php

declare(strict_types=1);

namespace Demo;

use PDO;
use PDOException;

/**
 * The public demo: everybody reads the same sample data, and the first change
 * gives the visitor a private copy. Nobody sees what somebody else typed.
 */
final class Visitor
{
    private const LIFETIME = 3600; // seconds since the last change

    private const MAX_COPIES = 300;

    private const MAX_PAGES = 256; // of 4 KB: 1 MB per copy

    public static function connect(): PDO
    {
        self::explainFullCopy();
        self::sendHeaders();
        session_cache_limiter(''); // sendHeaders() already says how to cache
        session_start();

        $known = $_SESSION !== [];
        $file = self::folder().'/'.($_SESSION['copy'] ??= bin2hex(random_bytes(16))).'.sqlite';

        if ($known && isset($_POST['reset'])) {
            @unlink($file);
            header('Location: /', response_code: 303);
            exit;
        }

        // A deployment renews the sample data, maybe with other tables: older copies are useless.
        if (is_file($file) && filemtime($file) < max(time() - self::LIFETIME, filemtime(Database::file()))) {
            unlink($file);
        }

        // Bots without a session never get a copy: their POST has no valid token anyway.
        if ($known && $_SERVER['REQUEST_METHOD'] === 'POST' && ! is_file($file)) {
            self::makeRoom();
            copy(Database::file(), $file);
        }

        if (! is_file($file)) {
            return Database::open(Database::file(), readOnly: true);
        }

        $pdo = Database::open($file);
        $pdo->exec('PRAGMA max_page_count = '.self::MAX_PAGES);

        return $pdo;
    }

    private static function sendHeaders(): void
    {
        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, no-transform'); // no-transform: Cloudflare would hide the sample emails
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    }

    private static function folder(): string
    {
        $folder = sys_get_temp_dir().'/php-data-grid-demo';

        if (! is_dir($folder)) {
            @mkdir($folder, 0700);
        }

        return $folder;
    }

    /**
     * Delete the expired copies, and the oldest ones if there are still too many.
     */
    private static function makeRoom(): void
    {
        $copies = [];

        foreach (glob(self::folder().'/*.sqlite') ?: [] as $file) {
            $copies[$file] = (int) @filemtime($file);
        }

        arsort($copies);
        $kept = 0;

        foreach ($copies as $file => $changed) {
            if ($changed < time() - self::LIFETIME || ++$kept >= self::MAX_COPIES) {
                @unlink($file);
            }
        }
    }

    private static function explainFullCopy(): void
    {
        set_exception_handler(static function (\Throwable $error): void {
            $full = $error instanceof PDOException && ($error->errorInfo[1] ?? null) === 13; // SQLITE_FULL
            http_response_code($full ? 507 : 500);
            error_log((string) $error);
            echo $full
                ? '<!doctype html><meta charset="utf-8"><p>Tu copia de la demo está llena.</p><form method="post" action="/"><button name="reset" value="1">Volver a los datos iniciales</button></form>'
                : '<!doctype html><meta charset="utf-8"><p>Algo falló en la demo. <a href="/">Volver</a></p>';
        });
    }
}
