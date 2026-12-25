<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$failed = 0;
$checks = 0;
function check(bool $ok, string $label): void
{
    global $failed, $checks;
    $checks++;
    echo ($ok ? 'ok  ' : 'not ok  ') . $label . "\n";
    if (!$ok) {
        $failed++;
    }
}

$_SERVER['REQUEST_URI'] = '/privacy';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['DOCUMENT_ROOT'] = $root;
$_SERVER['HTTP_HOST'] = 'tylilo.com';
putenv('TYLILO_DATA_DIR=' . sys_get_temp_dir() . '/tylilo-privacy-' . getmypid());
ob_start();
require $root . '/privacy.php';
$html = (string) ob_get_clean();
$text = html_entity_decode(strip_tags($html), ENT_QUOTES);

check(str_contains($text, 'Effective date: December 25, 2026') && str_contains($text, 'Last updated: December 25, 2026'), 'shows an effective date and a last-updated date');
check(str_contains($html, 'id="client-accounts"') && str_contains($text, 'password hash') && str_contains($text, 'tylilo_client') && str_contains($text, 'have your client account and record deleted'), 'covers client accounts: what is stored, sign-in data, and deletion');
check(str_contains($text, 'Requests from your account') && str_contains($text, 'Ask us') && str_contains($text, 'Later the same day: added that signed-in clients can change'), 'covers client self-edits and requests from Ask us');
check(str_contains($html, 'id="dnt"') && str_contains($text, 'Do Not Track') && str_contains($text, 'does not change what it does'), 'says how Do Not Track signals are handled');
check(str_contains($text, 'third parties') && str_contains($text, 'behavioral tracking'), 'says third-party behavioral tracking is not allowed');
check(str_contains($html, 'id="storage"') && str_contains($text, 'no advertising or tracking cookies'), 'summarizes cookies and local storage');
check(str_contains($html, 'id="summary"') && str_contains($text, 'HostM') && str_contains($text, 'email provider') && str_contains($text, 'Cloudflare'), 'lists categories of information and who receives them');
check(str_contains($html, 'href="mailto:ryan@tylilo.com"') && str_contains($html, 'id="review"'), 'says how to review or change information, by email');
check(str_contains($text, 'we will add a note below saying what changed'), 'says how changes are announced');
check(str_contains($html, 'id="inquiries"') && str_contains($text, 'up to 3 years after our last contact') && str_contains($text, 'under 16'), 'the inquiry section covers retention and children');
check(preg_match('/CCPA|GDPR|CalOPPA|European Economic Area|California/', $text) !== 1, 'describes practices without naming laws or saying any law does not apply');
foreach (['tyliloInquiryDraft', 'tylilo-theme', 'tyliloA2hsDismissed', 'redRainLbName', 'klondike.lbName', 'popSpiral.playerName', 'jungleRescueLbQueue', 'jjHi', 'crashcars.settings.v1'] as $key) {
    check(str_contains($html, $key), 'still names the leftover ' . $key . ' key');
}
check(str_contains($text, 'moved to udlr.games and are no longer on this site') && str_contains($html, '/arcade/migrate/') && str_contains($text, 'Saved arcade scores') && str_contains($text, 'December 25, 2026: the remaining UDLR pieces left this site') && str_contains($text, 'December 5, 2026: the UDLR Arcade moved to udlr.games'), 'says the Arcade moved, that the handoff page is gone, and that scores are no longer served');
check(!str_contains($text, 'Add to Home Screen note on the Arcade page') && !str_contains($text, 'Open Ideas') && !str_contains($text, 'can open Ideas'), 'no longer describes the Arcade, Alpha/Beta tab or Ideas page as part of this site');
check(str_contains($html, 'id="connected-tools"') && str_contains($text, 'drive.file') && str_contains($text, 'encrypted') && str_contains($text, 'Limited Use') && str_contains($text, 'Disconnect') && str_contains($text, 'Connected tools (team accounts)') && str_contains($text, 'such as Google). We do not sell it'), 'explains connected tools: Google Docs scope, encrypted tokens, who receives it, and disconnecting');
check(str_contains($text, 'December 4, 2026: added Connected tools'), 'notes the connected tools change');
check(str_contains($text, 'Create a new Doc') && str_contains($text, 'pasting its link') && str_contains($text, 'not checked by Google'), 'explains creating a Doc and adding a Doc by link');
echo "\n{$checks} checks, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
