<?php

declare(strict_types=1);

/**
 * Client requests (roadmap #93, from client feedback #3).
 *
 * Signed-in clients send an account-change, question, or other request
 * from /client/request.php instead of emailing a person. Requests are
 * stored in clients.json under "requests". The team is emailed at
 * TYLILO_CONTACT_EMAIL the same way the public contact form is. Admins
 * with the Clients permission work the open items at
 * /admin/client-requests.php.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/clients.php';
require_once __DIR__ . '/contact-lib.php';

const TYLILO_CLIENT_REQUESTS_TEXT_MAX = 5000;
const TYLILO_CLIENT_REQUESTS_PER_HOUR = 5;

/** @return array<string, string> */
function tylilo_client_request_types(): array
{
    return [
        'account_change' => 'Account change',
        'question' => 'Question',
        'other' => 'Other',
    ];
}

/** @param array<string, mixed> $item */
function tylilo_client_request_row(array $item): array
{
    $type = (string) ($item['type'] ?? '');
    if (!isset(tylilo_client_request_types()[$type])) {
        $type = 'other';
    }

    return [
        'id' => (int) ($item['id'] ?? 0),
        'client_id' => (int) ($item['client_id'] ?? 0),
        'account_id' => (int) ($item['account_id'] ?? 0),
        'client_name' => (string) ($item['client_name'] ?? ''),
        'company' => (string) ($item['company'] ?? ''),
        'contact_name' => (string) ($item['contact_name'] ?? ''),
        'username' => (string) ($item['username'] ?? ''),
        'email' => (string) ($item['email'] ?? ''),
        'type' => $type,
        'text' => (string) ($item['text'] ?? ''),
        'created_at' => (int) ($item['created_at'] ?? 0),
        'resolved' => (int) ($item['resolved'] ?? 0) === 1 ? 1 : 0,
        'resolved_at' => (int) ($item['resolved_at'] ?? 0),
        'resolved_by' => (string) ($item['resolved_by'] ?? ''),
    ];
}

/** @return list<array<string, mixed>> */
function tylilo_client_request_all(): array
{
    $rows = [];
    foreach (tylilo_clients_read()['requests'] ?? [] as $item) {
        if (is_array($item)) {
            $rows[] = tylilo_client_request_row($item);
        }
    }
    usort($rows, static fn (array $a, array $b): int => $b['created_at'] <=> $a['created_at'] ?: $b['id'] <=> $a['id']);

    return $rows;
}

/** @return list<array<string, mixed>> */
function tylilo_client_request_for_account(int $accountId): array
{
    return array_values(array_filter(tylilo_client_request_all(), static fn (array $r): bool => $r['account_id'] === $accountId));
}

function tylilo_client_request_get(int $id): ?array
{
    foreach (tylilo_client_request_all() as $row) {
        if ($row['id'] === $id) {
            return $row;
        }
    }

    return null;
}

function tylilo_client_request_open_count(): int
{
    $n = 0;
    foreach (tylilo_client_request_all() as $row) {
        if ($row['resolved'] !== 1) {
            $n++;
        }
    }

    return $n;
}

/**
 * @param array<string, mixed> $in
 * @return array{0: array{type: string, text: string}, 1: array<string, string>}
 */
function tylilo_client_request_clean(array $in): array
{
    $errors = [];
    $type = is_string($in['type'] ?? null) ? $in['type'] : '';
    if (!isset(tylilo_client_request_types()[$type])) {
        $errors['type'] = 'Choose what this request is about.';
        $type = '';
    }
    $text = is_string($in['text'] ?? null) ? trim(str_replace("\r\n", "\n", $in['text'])) : '';
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? $text;
    if ($text === '') {
        $errors['text'] = 'Write your request.';
    } elseif (mb_strlen($text) > TYLILO_CLIENT_REQUESTS_TEXT_MAX) {
        $errors['text'] = 'Keep your request to ' . number_format(TYLILO_CLIENT_REQUESTS_TEXT_MAX) . ' characters or fewer.';
    }

    return [['type' => $type !== '' ? $type : 'other', 'text' => $text], $errors];
}

/**
 * @param array<string, mixed> $current from tylilo_client_current()
 * @param array{type: string, text: string} $clean
 * @return array{0: int, 1: string}
 */
function tylilo_client_request_create(array $current, array $clean, ?int $now = null): array
{
    $now ??= time();
    $account = $current['account'];
    $client = $current['client'];
    $accountId = (int) $account['id'];
    $clientId = (int) $client['id'];
    $newId = 0;
    $error = '';
    tylilo_clients_with(static function (array $data) use ($account, $client, $accountId, $clientId, $clean, $now, &$newId, &$error): array {
        $recent = 0;
        foreach ($data['requests'] as $item) {
            if ((int) ($item['account_id'] ?? 0) === $accountId && $now - (int) ($item['created_at'] ?? 0) < 3600) {
                $recent++;
            }
        }
        if ($recent >= TYLILO_CLIENT_REQUESTS_PER_HOUR) {
            $error = 'You have sent several requests in the last hour. Please wait a little and try again.';

            return $data;
        }
        $newId = tylilo_clients_next_id($data['requests']);
        $data['requests'][] = [
            'id' => $newId,
            'client_id' => $clientId,
            'account_id' => $accountId,
            'client_name' => (string) ($client['name'] ?? ''),
            'company' => (string) ($client['company'] ?? ''),
            'contact_name' => (string) ($account['contact_name'] ?? ''),
            'username' => (string) ($account['username'] ?? ''),
            'email' => (string) ($account['email'] ?? ''),
            'type' => $clean['type'],
            'text' => $clean['text'],
            'created_at' => $now,
            'resolved' => 0,
            'resolved_at' => 0,
            'resolved_by' => '',
        ];
        tylilo_client_history_add($data, $clientId, ['username' => 'client:' . (string) ($account['username'] ?? '')], 'client-request', 'The client sent a request (' . $clean['type'] . ')');

        return $data;
    });
    if ($error !== '') {
        return [0, $error];
    }
    if ($newId > 0) {
        tylilo_client_activity(0, 'client:' . (string) ($account['username'] ?? ''), 'client-request', 'Client #' . $clientId . ' sent request #' . $newId);
        tylilo_client_request_mail(tylilo_client_request_get($newId) ?? []);
    }

    return [$newId, ''];
}

/** @param array<string, mixed> $row */
function tylilo_client_request_mail(array $row): bool
{
    if ($row === [] || (int) ($row['id'] ?? 0) < 1) {
        return false;
    }
    if (getenv('TYLILO_CLIENT_MAIL_OFF') === '1') {
        return false;
    }
    $types = tylilo_client_request_types();
    $kind = $types[$row['type'] ?? ''] ?? 'Request';
    $who = trim((string) ($row['company'] ?? '') !== '' ? (string) $row['company'] : (string) ($row['client_name'] ?? ''));
    $contact = trim((string) ($row['contact_name'] ?? '') . ((string) ($row['username'] ?? '') !== '' ? ' (' . $row['username'] . ')' : ''));
    $email = (string) ($row['email'] ?? '');
    $lines = [
        'A signed-in client sent a request from the client account.',
        '',
        'Request: #' . (int) $row['id'] . ' · ' . $kind,
        'Client: ' . ($who !== '' ? $who : 'Client #' . (int) ($row['client_id'] ?? 0)),
        'From: ' . ($contact !== '' ? $contact : 'A client'),
        'Email: ' . ($email !== '' ? $email : 'Not given'),
        'Sent: ' . tylilo_client_when((int) ($row['created_at'] ?? 0)),
        '',
        (string) ($row['text'] ?? ''),
        '',
        'Open in admin: ' . TYLILO_URL . '/admin/client-requests.php?id=' . (int) $row['id'],
    ];
    $fromName = $contact !== '' ? $contact : 'Tylilo client';
    $fromEmail = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : TYLILO_CONTACT_EMAIL;

    return tylilo_send_contact($fromName, $fromEmail, implode("\n", $lines), 'Client request: ' . $kind . ' (#' . (int) $row['id'] . ')');
}

/**
 * @param array<string, mixed> $actor
 */
function tylilo_client_request_set_resolved(int $id, bool $resolved, array $actor, ?int $now = null): bool
{
    $now ??= time();
    $ok = false;
    tylilo_clients_with(static function (array $data) use ($id, $resolved, $actor, $now, &$ok): array {
        foreach ($data['requests'] as $i => $item) {
            if ((int) ($item['id'] ?? 0) !== $id) {
                continue;
            }
            $data['requests'][$i]['resolved'] = $resolved ? 1 : 0;
            $data['requests'][$i]['resolved_at'] = $resolved ? $now : 0;
            $data['requests'][$i]['resolved_by'] = $resolved ? (string) ($actor['username'] ?? '') : '';
            $ok = true;
        }

        return $data;
    });

    return $ok;
}


/** @param array<string, mixed> $data */
function tylilo_client_request_delete_for_client(array &$data, int $clientId): void
{
    $data['requests'] = array_values(array_filter($data['requests'] ?? [], static fn ($item): bool => !is_array($item) || (int) ($item['client_id'] ?? 0) !== $clientId));
}

function tylilo_client_request_delete(int $id): bool
{
    $ok = false;
    tylilo_clients_with(static function (array $data) use ($id, &$ok): array {
        $before = count($data['requests']);
        $data['requests'] = array_values(array_filter($data['requests'], static fn ($item): bool => !is_array($item) || (int) ($item['id'] ?? 0) !== $id));
        $ok = count($data['requests']) < $before;

        return $data;
    });

    return $ok;
}

function tylilo_client_request_text_html(string $text): string
{
    return nl2br(tylilo_e($text), false);
}
