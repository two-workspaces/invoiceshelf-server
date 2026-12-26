<?php
// Router for `php -S` while InvoiceShelf isn't running: every path gets the page that says why.
// A page about something only the owner can fix answers 200, so Railway's health check passes
// and the service doesn't restart in a loop. While the entrypoint is still at work the health
// path answers 503, so a deploy counts as healthy only once InvoiceShelf itself answers.
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
if (is_file('/tmp/railway-notice/pending') && parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) === '/up') {
    http_response_code(503);
}
readfile('/tmp/railway-notice/index.html');
return true;
