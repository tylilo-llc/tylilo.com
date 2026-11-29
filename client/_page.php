<?php

declare(strict_types=1);

/* Shared start for /client/ pages. */

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/clients.php';

function tylilo_client_post(string $name): string
{
    return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
}

function tylilo_client_post_raw(string $name): string
{
    return is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
}

function tylilo_client_is_post(): bool
{
    return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
}
