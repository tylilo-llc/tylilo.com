<?php

declare(strict_types=1);

/*
 * JSON endpoint for the Contact Tylilo, LLC panel (assets/js/messages.js).
 * /client/ is outside the preview's Basic auth, so the signed-out sign-in
 * page can use it too. See includes/messages.php for storage, responders and
 * the polling transport.
 *
 *   GET  ?state=1      form token, who is sending, and the thread so far
 *   GET  ?since=ID     messages newer than ID (signed-in clients; polling)
 *   POST format=json   send a message: csrf, ty_extra (honeypot), text,
 *                      topic; guests also name, email and Turnstile
 */

require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/clients.php';
require_once dirname(__DIR__) . '/includes/contact-lib.php';
require_once dirname(__DIR__) . '/includes/messages.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');

$json = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};

tylilo_session_start();
$current = tylilo_client_current();
$account = is_array($current['account'] ?? null) ? $current['account'] : null;
$client = is_array($current['client'] ?? null) ? $current['client'] : null;
$accountId = $account !== null ? (int) $account['id'] : 0;
$guestKey = is_string($_SESSION['messages_key'] ?? null) ? $_SESSION['messages_key'] : '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$thread = static fn (): ?array => $accountId > 0 || $guestKey !== '' ? tylilo_messages_find($accountId, $guestKey) : null;

if ($method !== 'POST') {
    $t = $thread();
    if (isset($_GET['since'])) {
        $since = max(0, (int) $_GET['since']);
        $json(['ok' => true, 'messages' => $t !== null ? tylilo_messages_public($t, $since) : []]);
    }
    $mode = tylilo_messages_mode();
    $json([
        'ok' => true,
        'csrf' => tylilo_csrf_token(),
        'signed_in' => $accountId > 0,
        'name' => $account !== null ? (string) ($account['contact_name'] ?? '') : '',
        'mode' => $mode['name'],
        'poll' => $accountId > 0 ? $mode['poll'] : 0,
        'messages' => $t !== null ? tylilo_messages_public($t) : [],
    ]);
}

$fail = static function (array $errors) use ($json): void {
    $json(['ok' => false, 'errors' => $errors, 'csrf' => tylilo_csrf_token()]);
};

$expected = is_string($_SESSION['csrf'] ?? null) ? $_SESSION['csrf'] : '';
$token = tylilo_post_string($_POST, 'csrf');
if ($expected === '' || !hash_equals($expected, $token)) {
    $fail(['form' => 'We could not confirm that message. Please try again.']);
}
if (trim(tylilo_post_string($_POST, 'ty_extra')) !== '') {
    // Honeypot: look sent, store nothing.
    $json(['ok' => true, 'messages' => [], 'csrf' => tylilo_csrf_token()]);
}

$text = tylilo_messages_clean_text(tylilo_post_string($_POST, 'text'));
$topic = tylilo_post_string($_POST, 'topic');
$errors = [];
if ($text === '') {
    $errors['text'] = 'Please write a message.';
} elseif (tylilo_strlen($text) > TYLILO_MESSAGES_TEXT_MAX) {
    $errors['text'] = 'Messages can be up to 4,000 characters.';
}

if ($accountId > 0) {
    $name = (string) ($account['contact_name'] ?? '');
    $email = tylilo_messages_reply_to(['account_id' => $accountId, 'client_id' => (int) ($client['id'] ?? 0), 'guest_email' => '']);
    if ($errors === []) {
        $t = $thread();
        $recent = 0;
        foreach ($t['messages'] ?? [] as $m) {
            if ($m['sender'] === 'client' && (int) $m['at'] > time() - 3600) {
                $recent++;
            }
        }
        if ($recent >= TYLILO_MESSAGES_PER_HOUR) {
            $fail(['form' => 'Please wait a little while before sending another message.']);
        }
    }
} else {
    // Signed-out visitors: same checks as the contact form, including Turnstile.
    $name = str_replace(["\r", "\n", "\0"], '', trim(tylilo_post_string($_POST, 'name')));
    $email = str_replace(["\r", "\n", "\0"], '', trim(tylilo_post_string($_POST, 'email')));
    if ($name === '') {
        $errors['name'] = 'Please enter your name.';
    } elseif (tylilo_strlen($name) > 100) {
        $errors['name'] = 'Name must be 100 characters or fewer.';
    }
    if ($email === '') {
        $errors['email'] = 'Please enter your email address.';
    } elseif (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'That email address does not look valid.';
    }
    if ($errors === []) {
        require_once dirname(__DIR__) . '/includes/turnstile.php';
        $check = tylilo_turnstile_verify(tylilo_post_string($_POST, 'cf-turnstile-response'), is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '');
        if (!$check['ok']) {
            $fail(['form' => $check['error'], 'turnstile' => '1']);
        }
        if (tylilo_too_many_messages()) {
            $fail(['form' => 'Please wait a little while before sending another message.']);
        }
    }
}
if ($errors !== []) {
    $fail($errors);
}

if ($accountId === 0 && $guestKey === '') {
    $guestKey = bin2hex(random_bytes(16));
    $_SESSION['messages_key'] = $guestKey;
}
$who = ['account_id' => $accountId, 'client_id' => (int) ($client['id'] ?? 0), 'key' => $accountId > 0 ? '' : $guestKey, 'name' => $name, 'email' => $email];
$result = tylilo_messages_add_client($who, $text, $topic);
if ($accountId === 0) {
    tylilo_note_message_sent();
}

if ($result['notify']) {
    $threadId = (int) $result['thread']['id'];
    $topics = tylilo_messages_topics();
    $context = ($accountId > 0 ? 'From a client account: ' . tylilo_messages_from($result['thread']) : 'From the client sign-in page (not signed in)')
        . "\nTopic: " . ($topics[$topic] ?? 'none')
        . "\nRead and reply: " . rtrim(TYLILO_URL, '/') . '/admin/messages.php?id=' . $threadId;
    tylilo_send_contact($name !== '' ? $name : 'Client', $email !== '' ? $email : TYLILO_CONTACT_EMAIL, $context . "\n\n" . $text);
    require_once dirname(__DIR__) . '/includes/notify.php';
    tylilo_notify_message($threadId, (int) ($client['id'] ?? 0));
}

$public = tylilo_messages_public($result['thread']);
$ids = array_map(static fn (array $m): int => (int) $m['id'], $result['added']);
$json([
    'ok' => true,
    'messages' => array_values(array_filter($public, static fn (array $m): bool => in_array($m['id'], $ids, true))),
    'csrf' => tylilo_csrf_token(),
]);
