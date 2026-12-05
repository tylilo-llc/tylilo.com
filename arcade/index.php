<?php

declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/beta-arcade.php';
header('Cache-Control: no-store, private');

/**
 * UDLR ARCADE (partial removal, roadmap #68, Dec 5, 2026)
 * -------------------------------------------------------
 * The four live games (Solitaire, Red Rain, Pop Spiral, Jungle Rescue)
 * moved to udlr.games and are no longer part of this site. Their old
 * addresses redirect there (see /.htaccess). What stays here until UDLR
 * Site says otherwise: the Alpha/Beta games below, early.php, and the
 * shared leaderboard API (/api/scores.php).
 *
 * ALPHA/BETA GAMES
 * Listed in a section below the intro when at least one is marked visible
 * in admin. These builds have no box art, favicon, or UDLR splash, so the
 * tile is plain text: the name, a short description, and a Beta or Alpha
 * badge. Visibility is stored in the private data dir and takes effect
 * immediately. Do not add them to sitemap.xml for now. Games still open in
 * the same tab.
 */
$earlyGames = tylilo_arcade_visible_early_games();

$pageTitle = 'UDLR Arcade — Tylilo, LLC';
$pageDescription = 'The UDLR Arcade is a side project of browser games from Tylilo, LLC. The finished games now live at udlr.games, and early builds are tested here.';
$pageCanonical = TYLILO_URL . '/arcade/';
$pageRobots = 'index, follow';

require __DIR__ . '/../includes/head.php';
?>
<body>
  <a class="skip-link" href="#main">Skip to content</a>
  <header class="hero">
    <div class="hero-shapes" aria-hidden="true">
      <span class="blob a"></span>
      <span class="blob b"></span>
      <span class="blob c"></span>
    </div>
<?php require __DIR__ . '/../includes/topbar.php'; ?>
    <div class="hero-inner">
      <div class="logo-seal">
        <img src="/assets/img/logo-round.webp" alt="Tylilo logo" width="168" height="168">
      </div>
    </div>
  </header>

  <main id="main" tabindex="-1">
    <div class="wrap wide">
      <div class="card about-card arcade-lead">
        <img class="udlr-logo" src="<?= tylilo_e(tylilo_asset('/assets/img/udlr-logo.webp')) ?>" alt="UDLR logo" width="280" height="107" decoding="async" fetchpriority="high">
        <h1>UDLR Arcade</h1>
        <p>The UDLR Arcade is a side project I build with my sons.</p>
      </div>
      <section class="card about-card arcade-moved" aria-labelledby="arcade-moved-heading">
        <h2 id="arcade-moved-heading">The games have a new home</h2>
        <p>The finished UDLR games now live at <a href="https://udlr.games/" rel="noopener">udlr.games</a>. Early builds of new games are still tested here and appear below when one is open to try.</p>
      </section>
<?php if ($earlyGames !== []): ?>
      <section class="arcade-alpha" aria-labelledby="arcade-alpha-heading">
        <h2 id="arcade-alpha-heading">Alpha/Beta Games</h2>
        <div class="arcade-alpha-grid">
<?php foreach ($earlyGames as $game): ?>
          <article class="arcade-alpha-slot">
            <a class="arcade-alpha-tile" href="<?= tylilo_e($game['href']) ?>">
              <span class="arcade-alpha-badge"><?= tylilo_e($game['badge']) ?></span>
              <span class="arcade-alpha-name"><?= tylilo_e($game['title']) ?></span>
              <span class="arcade-alpha-desc"><?= tylilo_e($game['description']) ?></span>
            </a>
          </article>
<?php endforeach; ?>
        </div>
      </section>
<?php endif; ?>
    </div>
  </main>
  <script type="application/ld+json" nonce="<?= tylilo_e($cspNonce) ?>">
    <?= json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => 'UDLR Arcade',
        'url' => TYLILO_URL . '/arcade/',
        'description' => $pageDescription,
        'image' => TYLILO_URL . $pageImage,
        'isPartOf' => [
            '@type' => 'WebSite',
            'name' => TYLILO_SITE_NAME,
            'url' => TYLILO_URL . '/',
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) ?>
  </script>
<?php $pageA2hs = true; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
