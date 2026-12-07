<?php

/**
 * Страница 404 для адресов несуществующих серий (например /xx/ru).
 */

ob_start(static function (string $buffer, int $phase): string {
    if (
        ($phase & PHP_OUTPUT_HANDLER_FINAL)
        && $buffer === "<h1>404 Not Found</h1>\n"
        && http_response_code() === 404
    ) {
        $page = @file_get_contents(__DIR__ . '/assets/404.html');
        if ($page !== false) {
            header('Content-Type: text/html; charset=utf-8');
            return $page;
        }
    }
    return $buffer;
}, 8192);
