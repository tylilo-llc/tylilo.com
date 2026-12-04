<?php

declare(strict_types=1);

/*
 * The Tools page, shared by every kind of account (roadmap #78). The admin
 * page (admin/tools.php) and, later, the client page (client/tools.php,
 * roadmap #80) are thin wrappers that only say who the person is, what their
 * scope is, and how to draw the page. The screens, the Google flow, and the
 * checks are all here, so admin testing is the same test a client will get.
 *
 * Context keys:
 *   scope    string    `admin:<id>` or `client:<id>`
 *   path     string    this page's path (also the OAuth return address)
 *   actor_id int, actor string   who is acting (for the activity log)
 *   owner    bool      may see which repository secrets are missing
 *   csrf     string, csrf_ok callable(string): bool
 *   layout   callable(string $title, string $html): void
 *   log      callable(string $action, string $detail): void
 *
 * Flow: start empty, find a tool, connect it with the provider's own sign-in,
 * attach an item, and only then does it appear in lists and menus.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/tools-google.php';

/** @param array<string, string> $query */
function tylilo_tools_url(string $path, array $query = [], string $anchor = ''): string
{
    return $path . ($query !== [] ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '') . $anchor;
}

function tylilo_tools_redirect(string $path, array $query): never
{
    header('Location: ' . tylilo_tools_url($path, $query), true, 303);
    exit;
}

function tylilo_tools_post(string $name): string
{
    return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
}

/**
 * @return array<string, array{kind: string, text: string}>
 */
function tylilo_tools_notices(): array
{
    return [
        'connected' => ['kind' => 'success', 'text' => 'Google Docs is connected. Choose a Doc to attach.'],
        'denied' => ['kind' => 'error', 'text' => 'Google did not connect. Nothing was saved. You can try again whenever you like.'],
        'expired' => ['kind' => 'error', 'text' => 'That sign-in link expired or was already used. Start again from Connect.'],
        'failed' => ['kind' => 'error', 'text' => 'Google did not complete the connection. Nothing was saved. Try again in a moment.'],
        'no_files' => ['kind' => 'error', 'text' => 'Google Docs needs permission to open the Docs you choose, and that was not allowed. Nothing was saved. Try again and leave that permission ticked.'],
        'attached' => ['kind' => 'success', 'text' => 'The Doc is attached.'],
        'created' => ['kind' => 'success', 'text' => 'A new Google Doc was created in your Drive and attached.'],
        'linked' => ['kind' => 'success', 'text' => 'The link is attached. Google does not let this site look inside that Doc, so the title is the one you typed.'],
        'detached' => ['kind' => 'success', 'text' => 'The Doc was removed from here. It is not changed in Google.'],
        'disconnected' => ['kind' => 'success', 'text' => 'Google Docs is disconnected, and access was given back at Google. Nothing is connected now.'],
        'disconnected_local' => ['kind' => 'success', 'text' => 'Google Docs is disconnected here, but Google could not be reached to end its access. You can remove it yourself at myaccount.google.com/permissions.'],
    ];
}

/** @param array<string, mixed> $ctx */
function tylilo_tools_page(array $ctx): void
{
    $scope = (string) $ctx['scope'];
    $path = (string) $ctx['path'];
    $catalog = tylilo_tools_catalog();
    $redirectUri = TYLILO_URL . $path;
    $log = $ctx['log'];
    $errorText = '';
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');

    /* Google sends the person back here with ?state=…&code=… (or &error=…). */
    $state = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
    if ($state !== '' && (isset($_GET['code']) || isset($_GET['error']))) {
        $code = is_string($_GET['code'] ?? null) ? $_GET['code'] : '';
        $providerError = is_string($_GET['error'] ?? null) ? $_GET['error'] : '';
        $result = tylilo_tools_google_finish($scope, $state, $code, $providerError, $redirectUri);
        if ($result['ok']) {
            $log('tools-connect', 'Connected Google Docs');
            tylilo_tools_redirect($path, ['done' => 'connected']);
        }
        tylilo_tools_redirect($path, ['done' => $result['error']]);
    }

    $conn = tylilo_tools_connection($scope, 'google-docs');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = tylilo_tools_post('action');
        $csrfOk = ($ctx['csrf_ok'])(tylilo_tools_post('csrf'));
        if ($action === 'picker_token') {
            tylilo_tools_picker_token($conn, $csrfOk);
        }
        if (!$csrfOk) {
            $errorText = 'That request was not accepted. Please try again.';
        } elseif ($action === 'oauth_start') {
            $tool = tylilo_tools_post('tool');
            if (!isset($catalog[$tool])) {
                $errorText = 'Choose a tool from the list.';
            } else {
                $begin = tylilo_tools_google_begin($scope, $tool, $redirectUri);
                if ($begin['url'] === '') {
                    $errorText = 'Google is not set up on this site yet.';
                } else {
                    header('Location: ' . $begin['url'], true, 303);
                    exit;
                }
            }
        } elseif ($action === 'attach') {
            if ($conn === null) {
                $errorText = 'Connect Google Docs first.';
            } else {
                $docId = tylilo_tools_post('doc_id');
                $check = tylilo_tools_google_check_doc($conn, $docId);
                if (!$check['ok']) {
                    $errorText = $check['error'];
                } else {
                    $res = tylilo_tools_attach_doc($scope, (string) $conn['id'], $docId, $check['name']);
                    if ($res['ok']) {
                        $log('tools-attach', 'Attached a Google Doc');
                        tylilo_tools_redirect($path, ['done' => 'attached']);
                    }
                    $errorText = $res['error'];
                }
            }
        } elseif ($action === 'create_doc') {
            if ($conn === null || $conn['status'] !== 'ok') {
                $errorText = $conn === null ? 'Connect Google Docs first.' : 'Google access ended. Reconnect Google Docs, then try again.';
            } else {
                $made = tylilo_tools_google_create_doc($conn, tylilo_tools_post('doc_title'));
                if (!$made['ok']) {
                    $errorText = $made['error'];
                } else {
                    $res = tylilo_tools_attach_doc($scope, (string) $conn['id'], $made['id'], $made['name']);
                    if ($res['ok']) {
                        $log('tools-create', 'Created and attached a Google Doc');
                        tylilo_tools_redirect($path, ['done' => 'created']);
                    }
                    $errorText = $res['error'];
                }
            }
        } elseif ($action === 'attach_link') {
            if ($conn === null) {
                $errorText = 'Connect Google Docs first.';
            } else {
                $docId = tylilo_tools_doc_id_from_link(tylilo_tools_post('doc_link'));
                if ($docId === '') {
                    $errorText = 'That is not a link to a Google Doc. Copy the address of a Doc from your browser, it starts with https://docs.google.com/document/d/.';
                } else {
                    $check = tylilo_tools_google_check_doc($conn, $docId);
                    if ($check['ok']) {
                        $res = tylilo_tools_attach_doc($scope, (string) $conn['id'], $docId, $check['name']);
                    } elseif ($check['code'] === 'not_shared') {
                        // drive.file only lets this site look inside Docs picked or created through it.
                        // A pasted link can still be kept as a link, labelled as unchecked.
                        $title = tylilo_tools_clean_text(tylilo_tools_post('doc_title'), TYLILO_TOOLS_NAME_MAX);
                        $res = tylilo_tools_attach_doc($scope, (string) $conn['id'], $docId, $title !== '' ? $title : 'Google Doc', false);
                    } else {
                        $res = ['ok' => false, 'error' => $check['error'], 'attachment' => null];
                    }
                    if ($res['ok']) {
                        $log('tools-attach', $check['ok'] ? 'Attached a Google Doc from a link' : 'Attached a Google Doc link (not checked)');
                        tylilo_tools_redirect($path, ['done' => $check['ok'] ? 'attached' : 'linked']);
                    }
                    $errorText = $res['error'];
                }
            }
        } elseif ($action === 'detach') {
            if (tylilo_tools_detach_doc($scope, tylilo_tools_post('id')) !== null) {
                $log('tools-detach', 'Removed a Google Doc from Tools');
                tylilo_tools_redirect($path, ['done' => 'detached']);
            }
            $errorText = 'That Doc was not found.';
        } elseif ($action === 'disconnect') {
            $found = $conn !== null && tylilo_tools_post('tool') === 'google-docs' ? $conn : null;
            if ($found === null) {
                $errorText = 'That tool is not connected.';
            } else {
                $revoked = tylilo_tools_google_revoke($found);
                tylilo_tools_remove_connection($scope, (string) $found['id']);
                $log('tools-disconnect', 'Disconnected Google Docs' . ($revoked ? '' : ' (Google could not be reached to end access)'));
                tylilo_tools_redirect($path, ['done' => $revoked ? 'disconnected' : 'disconnected_local']);
            }
        }
        $conn = tylilo_tools_connection($scope, 'google-docs');
    }

    $q = is_string($_GET['q'] ?? null) ? tylilo_tools_cut(trim($_GET['q']), 80) : '';
    $cat = is_string($_GET['cat'] ?? null) ? trim($_GET['cat']) : '';
    if (!in_array($cat, tylilo_tools_categories(), true)) {
        $cat = '';
    }
    $connectKey = is_string($_GET['connect'] ?? null) && isset($catalog[$_GET['connect']]) && $conn === null ? $_GET['connect'] : '';
    $disconnectKey = is_string($_GET['disconnect'] ?? null) && $_GET['disconnect'] === 'google-docs' && $conn !== null ? 'google-docs' : '';
    $done = is_string($_GET['done'] ?? null) ? $_GET['done'] : '';
    $notice = tylilo_tools_notices()[$done] ?? null;
    $csrf = tylilo_e((string) $ctx['csrf']);
    $e = 'tylilo_e';

    $html = '';
    if ($errorText !== '') {
        $html .= '<div class="form-status error" role="alert"><p>' . $e($errorText) . '</p></div>';
    } elseif ($notice !== null) {
        $html .= '<div class="form-status ' . $e($notice['kind']) . '" role="' . ($notice['kind'] === 'error' ? 'alert' : 'status') . '"><p>' . $e($notice['text']) . '</p></div>';
    }

    /* Step 2: what connecting means, then Google's own sign-in. */
    if ($connectKey !== '') {
        $meta = $catalog[$connectKey];
        $html .= '<section class="card tools-step" aria-labelledby="tools-step-title" id="tools-step"><h2 id="tools-step-title">Connect ' . $e($meta['name']) . '</h2>';
        $html .= '<p>You will sign in on Google’s own page. Tylilo, LLC never sees your Google password.</p>';
        $html .= '<ul class="tools-facts"><li><strong>What we ask Google for:</strong> access only to the Docs you choose to attach, not your whole Drive, and your email address so this page can show which account is connected.</li>';
        $html .= '<li><strong>What we keep:</strong> encrypted access keys, that email address, and the name and link of each Doc you attach.</li>';
        $html .= '<li><strong>Your control:</strong> disconnect here at any time, or remove access at myaccount.google.com/permissions.</li></ul>';
        if (tylilo_tools_google_ready()) {
            $html .= '<form method="post" action="' . $e($path) . '"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="oauth_start"><input type="hidden" name="tool" value="' . $e($connectKey) . '">';
            $html .= '<div class="tools-form-actions"><button class="btn send" type="submit">Continue to Google</button><a class="tools-cancel" href="' . $e($path) . '">Cancel</a></div></form>';
        } else {
            $missing = tylilo_tools_google_missing();
            $html .= '<div class="form-status" role="status"><p>' . ($ctx['owner'] ? 'Google is not set up on this site yet. Add ' . $e(implode(', ', $missing)) . ' as repository secrets in GitHub, then rerun the preview deploy. The steps are in AGENTS.md under Tools.' : $e($meta['name']) . ' is not available right now.') . '</p></div>';
            $html .= '<p><a class="tools-cancel" href="' . $e($path) . '">Back to Tools</a></p>';
        }
        $html .= '</section>';
    }

    /* Disconnect: say what happens first. */
    if ($disconnectKey !== '') {
        $html .= '<section class="card tools-step" aria-labelledby="tools-step-title" id="tools-step"><h2 id="tools-step-title">Disconnect Google Docs?</h2>';
        $html .= '<p>This gives access back at Google and removes the Docs attached here. Your Docs in Google are not changed or deleted. You can connect again whenever you like.</p>';
        $html .= '<form method="post" action="' . $e($path) . '"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="disconnect"><input type="hidden" name="tool" value="google-docs">';
        $html .= '<div class="tools-form-actions"><button class="btn send" type="submit">Disconnect Google Docs</button><a class="tools-cancel" href="' . $e($path) . '">Keep it connected</a></div></form></section>';
    }

    /* Your tools: only what is connected. */
    $html .= '<section class="card tools-yours" aria-labelledby="tools-yours-title"><h2 id="tools-yours-title">Your tools</h2>';
    if ($conn === null) {
        $html .= '<p>Nothing is connected yet. Add a tool below. Tools you connect show up here and in your menu.</p>';
    } else {
        $docs = tylilo_tools_attachments($scope);
        $html .= '<ul class="tools-list"><li class="tools-item tools-conn"><div class="tools-item-main"><h3>Google Docs</h3>';
        $html .= '<p class="tools-item-tool">' . ($conn['status'] === 'reauth' ? 'Google access ended. Reconnect to keep using it.' : ($conn['account'] !== '' ? 'Connected as ' . $e((string) $conn['account']) : 'Connected')) . '</p></div>';
        $html .= '<div class="tools-item-actions">';
        if ($conn['status'] === 'reauth') {
            $html .= '<form method="post" action="' . $e($path) . '"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="oauth_start"><input type="hidden" name="tool" value="google-docs"><button type="submit" class="tools-connect-btn">Reconnect Google Docs</button></form>';
        } else {
            $cfg = tylilo_tools_google_config();
            if ($cfg['api_key'] !== '' && $cfg['project_number'] !== '') {
                $html .= '<button type="button" class="tools-connect-btn" id="tools-pick" hidden data-endpoint="' . $e($path) . '" data-csrf="' . $csrf . '">Choose a Doc</button>';
            }
        }
        $html .= '<a class="tools-edit" href="' . $e(tylilo_tools_url($path, ['disconnect' => 'google-docs'], '#tools-step')) . '">Disconnect<span class="visually-hidden"> Google Docs</span></a></div>';
        $html .= '<div class="tools-docs"><h4>Attached Docs</h4>';
        if ($docs === []) {
            $html .= '<p class="tools-item-tool">No Docs attached yet.' . ($conn['status'] === 'ok' ? ' Choose a Doc, create one, or add a link.' : '') . '</p>';
        } else {
            $html .= '<ul class="tools-doclist">';
            foreach ($docs as $doc) {
                $name = $doc['name'] !== '' ? $doc['name'] : 'Untitled document';
                $html .= '<li class="tools-doc"><span class="tools-doc-name">' . $e($name) . (($doc['verified'] ?? true) ? '' : ' <span class="tools-unchecked">Link only, not checked by Google</span>') . '</span><span class="tools-item-actions">';
                $html .= '<a class="tools-open" href="' . $e($doc['url']) . '" target="_blank" rel="noopener noreferrer">Open in Google Docs<span class="visually-hidden"> (' . $e($name) . ', opens in a new tab)</span></a>';
                $html .= '<form method="post" action="' . $e($path) . '"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="detach"><input type="hidden" name="id" value="' . $e($doc['id']) . '"><button type="submit" class="tools-disconnect">Remove<span class="visually-hidden"> ' . $e($name) . '</span></button></form>';
                $html .= '</span></li>';
            }
            $html .= '</ul>';
        }
        if ($conn['status'] === 'ok') {
            $html .= tylilo_tools_other_ways($path, $csrf, $e);
            $html .= '<p class="tools-count" id="tools-pick-status" role="status" aria-live="polite"></p>';
            $html .= '<noscript><p class="field-hint">Google’s Doc picker needs JavaScript. Use “Other ways to attach a Doc” below instead.</p></noscript>';
            $html .= '<form method="post" action="' . $e($path) . '" id="tools-attach-form"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="attach"><input type="hidden" name="doc_id" value=""></form>';
        }
        $html .= '</div></li></ul>';
        $html .= '<p class="field-hint tools-note">Removing a Doc or disconnecting only changes what this site keeps. Your files in Google are not touched.</p>';
    }
    $html .= '</section>';

    /* Add a tool: search and browse, like an app directory. */
    $cats = tylilo_tools_categories();
    $shown = tylilo_tools_search($q, $cat);
    $html .= '<section class="card tools-connect" aria-labelledby="tools-connect-title"><h2 id="tools-connect-title">Add a tool</h2>';
    $html .= '<p>Search or browse, then connect the tool you want. Nothing is connected until you do it.</p>';
    $html .= '<form class="tools-search" method="get" action="' . $e($path) . '" role="search" aria-label="Search tools"><label for="tools-q">Search tools</label>';
    $html .= '<div class="tools-search-row"><input id="tools-q" name="q" type="search" maxlength="80" autocomplete="off" spellcheck="false" aria-describedby="tools-count" value="' . $e($q) . '">';
    if ($cat !== '') {
        $html .= '<input type="hidden" name="cat" value="' . $e($cat) . '">';
    }
    $html .= '<button class="btn send tools-search-btn" type="submit">Search</button></div></form>';
    if (count($cats) > 1) {
        $html .= '<nav class="tools-cats" aria-label="Tool categories"><ul><li><a href="' . $e(tylilo_tools_url($path, $q !== '' ? ['q' => $q] : [])) . '" data-cat=""' . ($cat === '' ? ' aria-current="true"' : '') . '>All</a></li>';
        foreach ($cats as $c) {
            $html .= '<li><a href="' . $e(tylilo_tools_url($path, array_filter(['q' => $q, 'cat' => $c]))) . '" data-cat="' . $e($c) . '"' . ($cat === $c ? ' aria-current="true"' : '') . '>' . $e($c) . '</a></li>';
        }
        $html .= '</ul></nav>';
    }
    $countText = count($shown) === 1 ? '1 tool' : count($shown) . ' tools';
    $html .= '<p class="tools-count" id="tools-count" aria-live="polite">' . $e($q !== '' || $cat !== '' ? $countText . ' match' : $countText . ' available') . '</p>';
    $html .= '<ul class="tools-catalog" id="tools-catalog"' . ($shown === [] ? ' hidden' : '') . '>';
    foreach ($catalog as $key => $meta) {
        $connected = $key === 'google-docs' && $conn !== null;
        $html .= '<li class="tools-tool" data-category="' . $e($meta['category']) . '" data-search="' . $e(strtolower($meta['name'] . ' ' . $meta['category'] . ' ' . $meta['summary'])) . '"' . (isset($shown[$key]) ? '' : ' hidden') . '>';
        $html .= '<div class="tools-tool-main"><h3>' . $e($meta['name']) . '</h3><p>' . $e($meta['summary']) . '</p><p class="tools-tool-meta"><span class="tools-chip">' . $e($meta['category']) . '</span></p></div>';
        if ($connected) {
            $html .= '<span class="tools-state">Connected</span>';
        } elseif ($connectKey === $key) {
            $html .= '<span class="tools-state">Connecting</span>';
        } else {
            $html .= '<a class="tools-connect-btn" href="' . $e(tylilo_tools_url($path, array_filter(['connect' => $key, 'q' => $q, 'cat' => $cat]), '#tools-step')) . '" aria-label="' . $e('Connect ' . $meta['name']) . '">Connect</a>';
        }
        $html .= '</li>';
    }
    $html .= '</ul>';
    $html .= '<p class="tools-none" id="tools-none"' . ($shown === [] ? '' : ' hidden') . '>No tools match that search. <a href="' . $e($path) . '">Show all tools</a>.</p>';
    $html .= '<p class="field-hint tools-note">Each tool signs in with its own provider. Tylilo, LLC keeps only an encrypted access key and what you attach, and never your password for that provider.</p>';
    $html .= '</section>';
    $html .= '<script src="' . $e(tylilo_asset('/assets/js/tools.js')) . '" defer></script>';

    ($ctx['layout'])('Tools', $html);
}

/**
 * Ways to attach a Doc that need no third-party cookies. Google's picker runs
 * in a Google frame, and a browser that blocks cross-site cookies (Safari by
 * default) makes Google show "Can't access your Google Account". These are
 * plain forms to this site, so they work in every browser, with or without
 * JavaScript.
 *
 * @param callable(string): string $e
 */
function tylilo_tools_other_ways(string $path, string $csrf, callable $e): string
{
    $form = static fn (string $action): string => '<form class="tools-other-form" method="post" action="' . $e($path) . '"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="action" value="' . $action . '">';
    $h = '<details class="tools-other" id="tools-other"><summary>Other ways to attach a Doc</summary>';
    $h .= '<p class="field-hint">Google’s Doc picker needs your browser to allow cookies from Google. Safari and some privacy settings block them, and Google then says it can’t access your account. These ways don’t need them.</p>';
    $h .= $form('create_doc') . '<h5>Create a new Doc</h5><div class="tools-other-row"><div><label for="tools-new-title">Title (optional)</label><input id="tools-new-title" name="doc_title" type="text" maxlength="120" autocomplete="off"></div><button type="submit" class="btn send">Create and attach</button></div></form>';
    $h .= $form('attach_link') . '<h5>Add a Doc by link</h5><div class="tools-other-row"><div><label for="tools-link">Link to the Doc</label><input id="tools-link" name="doc_link" type="url" maxlength="2048" autocomplete="off" spellcheck="false" placeholder="https://docs.google.com/document/d/…" aria-describedby="tools-link-hint" required></div></div>';
    $h .= '<div class="tools-other-row"><div><label for="tools-link-title">Title (optional)</label><input id="tools-link-title" name="doc_title" type="text" maxlength="120" autocomplete="off"></div><button type="submit" class="btn send">Add link</button></div>';
    $h .= '<p class="field-hint" id="tools-link-hint">Google only lets this site look inside Docs chosen in its picker or created here. Any other link is kept as a link, marked “not checked by Google”, with the title you type.</p></form>';
    $h .= '</details>';

    return $h;
}

/**
 * JSON for the Doc picker: a short-lived access token for the person's own
 * Google connection, plus the Picker's public key and project number. Only
 * with a good CSRF token, only for their own scope, and never cached.
 *
 * @param array<string, mixed>|null $conn
 */
function tylilo_tools_picker_token(?array $conn, bool $csrfOk): never
{
    $send = static function (int $status, array $body): never {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($body, JSON_UNESCAPED_SLASHES);
        exit;
    };
    if (!$csrfOk) {
        $send(403, ['ok' => false, 'error' => 'That request was not accepted. Reload the page and try again.']);
    }
    $cfg = tylilo_tools_google_config();
    if ($conn === null || $cfg['api_key'] === '' || $cfg['project_number'] === '') {
        $send(409, ['ok' => false, 'error' => 'Connect Google Docs first.']);
    }
    $access = tylilo_tools_google_access($conn);
    if ($access['token'] === '') {
        $send(409, ['ok' => false, 'error' => $access['error'] === 'reauth' ? 'Google access ended. Reload the page and choose Reconnect Google Docs.' : 'Google could not be reached. Try again in a moment.']);
    }
    $send(200, ['ok' => true, 'token' => $access['token'], 'api_key' => $cfg['api_key'], 'app_id' => $cfg['project_number']]);
}
