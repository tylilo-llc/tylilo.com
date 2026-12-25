<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Privacy — Tylilo';
$pageDescription = 'What tylilo.com collects: the contact form, one session cookie, and settings the browser keeps on your device.';
$pageCanonical = TYLILO_URL . '/privacy';
$pageRobots = 'index, follow';

require __DIR__ . '/includes/head.php';
?>
<body>
  <a class="skip-link" href="#main">Skip to content</a>
  <header class="hero">
    <div class="hero-shapes" aria-hidden="true">
      <span class="blob a"></span>
      <span class="blob b"></span>
      <span class="blob c"></span>
    </div>
<?php require __DIR__ . '/includes/topbar.php'; ?>
    <div class="hero-inner">
      <div class="logo-seal">
        <img src="/assets/img/logo-round.webp" alt="Tylilo logo" width="168" height="168">
      </div>
    </div>
  </header>

  <main id="main" tabindex="-1">
    <div class="wrap solo">
      <article class="card about-card prose">
        <p class="kicker">Privacy</p>
        <h1>Privacy</h1>
        <p><strong>Effective date:</strong> December 25, 2026</p>
        <p>Tylilo, LLC (“Tylilo”) runs <a href="/">tylilo.com</a>. This page says what the site actually does with information. It is short on purpose.</p>

        <h2>Contact form</h2>
        <p>If you write to us, the form asks for your name, email address, and message. We email those three things to ourselves so we can read them and reply. The site does not show our mailbox address. The site does not sell that information, and it does not send it to advertisers or other companies.</p>
        <p>We do not keep a database of messages. Your words sit in a temporary server session only long enough to show a thank-you or an error, and then that copy is removed. The same session holds a security token and the times of recent sends (five messages in 30 minutes) so the form is harder to spam. The site code does not write your message into its own log file. The email itself goes out through the web host’s mail system, which is how it reaches us.</p>
        <p>Before a message is accepted, the form asks Cloudflare Turnstile to tell a person from a bot. Cloudflare processes the visitor’s signals for that check, including the IP address, browser type, and the site the form was on. We do not use Turnstile for advertising. Cloudflare’s description of that processing is in the <a href="https://www.cloudflare.com/turnstile-privacy-policy/">Turnstile Privacy Addendum</a>.</p>

        <h2>Cookies</h2>
        <p>The homepage sets one cookie named <code>tylilo</code>. It is a session cookie: it lasts until you close the browser. It is HttpOnly, so page scripts cannot read it, and SameSite is Lax. When you visit over HTTPS, it is also marked Secure.</p>
        <p>Signing in at the private admin area uses that same cookie so the browser stays signed in. The cookie is necessary for the login. There is no public sign-up. A team account is created only when someone opens an invite from the owner.</p>
        <p>That cookie exists so the contact form can tell a real visit from a forged or repeated one. It is not a tracking cookie. The site does not set advertising cookies.</p>

        <h2>Team accounts</h2>
        <p>People who help run the site can sign in. There is no public sign-up. The owner can invite someone with a one-time link that works once and expires after 7 days. The owner can also make a one-time password reset link. We store a hash of that link, not the link itself. It expires after 24 hours. When it is used we mark the hash used, and when a newer link is created the older unused one is deleted. We store the username, a password hash, optional authenticator-app setup, the permissions the owner chose, private notes and to-dos, and an activity log of who did what and when. That stays in the site’s private storage. It is not shown on the public pages. The owner can see team members’ notes and to-dos. The owner’s own notes and to-dos stay private. Game ideas and game feedback now live on udlr.games. Older idea, comment, sketch, and feedback records may still sit in this site’s private storage until they are cleaned up separately. They are not shown on the public pages, and this site no longer serves those files. Early games, labeled Alpha or Beta (today Crash Cars, Jumpy Jumperton and Starbase Defender, all Alpha), are listed on the Arcade under Alpha/Beta Games only when the owner chooses to show them, and the owner can show or hide each one at any time from the admin Alpha/Beta tab. A hidden early game is not publicly reachable. It can be opened only by signed-in people the owner allows. The signed-in player for those games does not let them call this site.</p>

        <h2>Saved on your device</h2>
        <p>If you pick Light, Dark, or Auto, the browser stores that choice in local storage under <code>tylilo-theme</code>. It stays on your device. The site does not send it to us.</p>
        <p>If you close the Add to Home Screen note on the Arcade page, the browser stores that under <code>tyliloA2hsDismissed</code>. It stays on your device so the note stays closed. The site does not send it to us.</p>
        <p>UDLR games now run on <a href="https://udlr.games/">udlr.games</a>. Requests for <code>/arcade/</code> on this site redirect there. Older visits may have left game settings, high scores, splash flags, and leaderboard names in this browser’s local storage or cookies, under keys such as <code>klondike.draw</code>, <code>redRainLbName</code>, <code>popSpiral.best</code>, <code>jungleRescueHi</code>, and <code>udlr_splash_seen_</code>. Those values stay on your device. This site does not send them to us, and it no longer accepts new arcade leaderboard saves.</p>
        <p>Some early games can also save on this device. Jumpy Jumperton stores a high score under <code>jjHi</code> and the on-screen control choice under <code>jjCtl</code>. It does not contact other sites. Starbase Defender does not save anything on the device and does not contact other sites. Crash Cars, an Alpha game listed under Alpha/Beta Games, stores its settings under <code>crashcars.settings.v1</code>. It does not write radio-station data, and it does not contact radio or stream services. Crash Cars still loads its 3D code from jsDelivr and two display fonts from Google Fonts. Those requests go to those services, not to Tylilo. None of these saves are shown on the public pages.</p>

        <h2>Arcade leaderboard</h2>
        <p>This site no longer keeps a shared arcade leaderboard. New scores are saved on udlr.games. Older names and scores from the retired tylilo.com leaderboard may still sit in private storage on this host until they are cleaned up separately. They are not shown on the public pages.</p>

        <h2>What we don’t add</h2>
        <p>The site code does not include analytics, ads, or third-party tracking scripts. The contact form loads Cloudflare Turnstile, described above, only to tell people from bots. Fonts are files on this site, not a font service.</p>

        <h2>Hosting</h2>
        <p>The site is hosted on HostM. Like most web hosts, their servers may keep ordinary access logs, such as an IP address, browser type, and the time of a visit. This site’s pages do not turn on a separate analytics log.</p>

        <h2>Asking about your information</h2>
        <p>You can ask what we have from a message you sent, or from an older leaderboard name still stored on this host, ask us to correct it, or ask us to delete it. Use the <a href="/#contact">contact form</a>.</p>
        <p>If you are in the UK or the European Economic Area, you can make those requests about the message you sent us or an older leaderboard name. If you are in California, you can ask us to tell you what we have from that message or name and to delete it. We do not sell personal information.</p>
        <p>This site is not directed at children under 13, and we do not knowingly collect information from them.</p>

        <h2>Changes</h2>
        <p>If this page changes, the new version will be posted here and the effective date above will change.</p>
      </article>
    </div>
  </main>
  <script type="application/ld+json" nonce="<?= tylilo_e($cspNonce) ?>">
    <?= json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'WebPage',
        'name' => 'Privacy',
        'url' => TYLILO_URL . '/privacy',
        'description' => $pageDescription,
        'dateModified' => '2026-11-28',
        'isPartOf' => [
            '@type' => 'WebSite',
            'name' => TYLILO_SITE_NAME,
            'url' => TYLILO_URL . '/',
        ],
        'publisher' => [
            '@type' => 'Organization',
            'name' => TYLILO_LEGAL_NAME,
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) ?>
  </script>
<?php require __DIR__ . '/includes/footer.php'; ?>
