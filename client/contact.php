<?php

declare(strict_types=1);

// The footer contact window on client pages posts here. /client/ is reachable
// on the preview without its Basic auth, so people on the sign-in page can use
// it too. The handling (Turnstile, CSRF, honeypot, rate limit, email, phone
// alert) is the site contact form in /contact.php.
require dirname(__DIR__) . '/contact.php';
