<?php

declare(strict_types=1);

require __DIR__ . '/_page.php';

if (!tylilo_client_is_post()) {
    header('Location: /client/', true, 303);
    exit;
}
if (tylilo_client_csrf_ok(tylilo_client_post('csrf'))) {
    tylilo_client_session_end();
    header('Location: /client/?bye=1', true, 303);
    exit;
}
header('Location: /client/', true, 303);
