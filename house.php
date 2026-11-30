<?php

// What the Leo house calls on the CRM machine, over the private network only (port 9090 is never
// given a public address in fly.toml). Two things: GET /_house/ok, and POST /_house/workspaces with
// the house key, which makes a business its workspace and key (`provision.php`).
//
// It runs under PHP's own small server, which is enough for a call made once per business.

declare(strict_types=1);

function reply(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body);
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path === '/_house/ok') {
    reply(200, ['ok' => true]);
    return;
}

$key = trim((string) getenv('CRM_HOUSE_KEY'));
$given = preg_replace('/^Bearer\s+/i', '', (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
if (strlen($key) < 32 || ! is_string($given) || ! hash_equals(hash('sha256', $key), hash('sha256', $given))) {
    reply(404, ['error' => 'Not found']);
    return;
}

if ($path === '/_house/workspaces' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $body = (string) file_get_contents('php://input', false, null, 0, 20000);
    $run = proc_open(['php', '/opt/leo/provision.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, '/var/www/html');
    if (! is_resource($run)) {
        reply(500, ['error' => 'The workspace could not be started.']);
        return;
    }
    fwrite($pipes[0], $body);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($run);
    $said = json_decode((string) $out, true);
    if (! is_array($said) || ! isset($said['status'])) {
        error_log('crm house: provision said nothing usable: '.substr((string) $err.(string) $out, 0, 800));
        reply(500, ['error' => 'The workspace was not made.']);
        return;
    }
    $status = (int) $said['status'];
    unset($said['status']);
    if ($status >= 400) {
        error_log('crm house: '.($said['error'] ?? $status));
    }
    reply($status, $said);
    return;
}

reply(404, ['error' => 'Not found']);
