<?php

declare(strict_types=1);

/*
 * Preview only. See includes/client-gate.php. A request reaches this file
 * only through the .htaccess rewrite for a signed-in client (no Basic auth,
 * tylilo_client cookie present). The page it serves is required at the top
 * level of this file so the page's globals behave as usual.
 */

define('TYLILO_SEND_HEADERS', false);
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/clients.php';
require_once dirname(__DIR__) . '/includes/client-gate.php';
require_once dirname(__DIR__) . '/includes/client-feedback.php';

$tyliloGateMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$tyliloGateQuery = is_string($_SERVER['QUERY_STRING'] ?? null) ? (string) $_SERVER['QUERY_STRING'] : '';
$tyliloGateUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$tyliloGateRoute = tylilo_client_gate_route($tyliloGateUri, dirname(__DIR__), $tyliloGateQuery);

if (!tylilo_is_preview() || $tyliloGateRoute['type'] === 'self') {
    // Never a page of its own, and never active on the live site.
    tylilo_send_core_headers();
    http_response_code(404);
    require dirname(__DIR__) . '/404.php';
    exit;
}

$tyliloGateClient = tylilo_client_current();
if ($tyliloGateClient === null) {
    tylilo_client_set_cookie(TYLILO_CLIENT_COOKIE, '', time() - 3600);
    header('Cache-Control: no-store, private');
    $tyliloGatePath = parse_url($tyliloGateUri, PHP_URL_PATH);
    $tyliloGateNext = $tyliloGateMethod === 'GET' ? tylilo_client_safe_next($tyliloGateUri) : '/client/';
    header('Location: /client/?signed_out=1' . ($tyliloGateNext !== '/client/' ? '&next=' . rawurlencode($tyliloGateNext) : ''), true, 303);
    exit;
}

if ($tyliloGateRoute['type'] === 'deny') {
    tylilo_send_core_headers();
    http_response_code(403);
    if (($tyliloGateRoute['reason'] ?? '') === 'arcade') {
        tylilo_client_layout('Not available', '<div class="card" role="alert"><h2>The Arcade isn’t part of client accounts</h2><p>Your client account covers Tylilo, LLC’s consulting and business pages on the preview.</p><p><a href="/">Go to the preview home page</a> or <a href="/client/">your account</a>.</p></div>', $tyliloGateClient);
        exit;
    }
    tylilo_client_layout('Not available', '<div class="card" role="alert"><h2>Client accounts can’t open this page</h2><p>This part of the preview is for the Tylilo team only.</p><p><a href="/">Go to the preview home page</a> or <a href="/client/">your account</a>.</p></div>', $tyliloGateClient);
    exit;
}
if ($tyliloGateRoute['type'] === 'redirect') {
    header('Location: ' . $tyliloGateRoute['location'], true, 301);
    exit;
}
if ($tyliloGateRoute['type'] === 'static') {
    if (!in_array($tyliloGateMethod, ['GET', 'HEAD'], true)) {
        http_response_code(405);
        header('Allow: GET, HEAD');
        exit;
    }
    tylilo_client_gate_send_static($tyliloGateRoute['file'], $tyliloGateMethod, $tyliloGateQuery);
    exit;
}
if ($tyliloGateRoute['type'] === 'notfound') {
    tylilo_send_core_headers();
    http_response_code(404);
    $tyliloGateRoute = ['type' => 'php', 'file' => dirname(__DIR__) . '/404.php'];
}

// A public PHP page. Make it look like a direct request for that file.
$tyliloGateFile = $tyliloGateRoute['file'];
foreach ($tyliloGateRoute['get'] ?? [] as $tyliloGateKey => $tyliloGateValue) {
    $_GET[$tyliloGateKey] = $tyliloGateValue;
    $_REQUEST[$tyliloGateKey] = $tyliloGateValue;
}
define('TYLILO_CLIENT_VIEW', (string) ($tyliloGateClient['account']['contact_name'] ?? ''));
define('TYLILO_CLIENT_FEEDBACK_HERE', tylilo_client_feedback_open_for($tyliloGateClient));
$tyliloGateRel = substr($tyliloGateFile, strlen(dirname(__DIR__)));
$_SERVER['SCRIPT_FILENAME'] = $tyliloGateFile;
$_SERVER['SCRIPT_NAME'] = $tyliloGateRel;
$_SERVER['PHP_SELF'] = $tyliloGateRel;
chdir(dirname($tyliloGateFile));
tylilo_send_core_headers();
unset($tyliloGateMethod, $tyliloGateQuery, $tyliloGateUri, $tyliloGateRoute, $tyliloGateClient, $tyliloGateKey, $tyliloGateValue, $tyliloGateRel);
require $tyliloGateFile;
