<?php

declare(strict_types=1);

/*
 * Help center: /help (topics, live search) and /help/<topic> (one page per
 * topic, one section per article). Content: includes/help-content.php.
 * Public, like Privacy and Accessibility: it describes the client side of the
 * site and is linked from the footer and from the client account.
 */

require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/help.php';

$slug = is_string($_GET['category'] ?? null) ? strtolower(trim($_GET['category'])) : '';
$category = null;
if ($slug !== '') {
    $category = preg_match('/\A[a-z0-9-]{1,60}\z/', $slug) === 1 ? tylilo_help_category($slug) : null;
    if ($category === null) {
        http_response_code(404);
        require __DIR__ . '/404.php';
        exit;
    }
}

$query = '';
$found = ['mode' => 'empty', 'results' => []];
if ($category === null && is_string($_GET['q'] ?? null)) {
    $query = trim((string) preg_replace('/\s+/u', ' ', mb_substr($_GET['q'], 0, 100, 'UTF-8')));
    $found = tylilo_help_search($query);
}

$categories = tylilo_help_categories();
$reviewed = tylilo_help_reviewed_label();
$pageStylesheets = ['/assets/css/help.css'];
$pageHelp = $category === null;
$helpCrumbs = [['Home', TYLILO_URL . '/'], ['Help center', TYLILO_URL . '/help']];

if ($category === null) {
    $pageTitle = 'Help center — Tylilo, LLC';
    $pageDescription = 'Search and browse help for Tylilo, LLC: signing in, your client account, messages, contacting us, consulting inquiries, feedback, privacy, and accessibility.';
    $pageCanonical = TYLILO_URL . '/help';
    $pageRobots = $query !== '' ? 'noindex, follow' : 'index, follow';
} else {
    $pageTitle = $category['title'] . ' — Help center — Tylilo, LLC';
    $pageDescription = $category['description'];
    $pageCanonical = TYLILO_URL . '/help/' . $category['slug'];
    $pageRobots = 'index, follow';
    $helpCrumbs[] = [$category['title'], $pageCanonical];
}

require __DIR__ . '/includes/head.php';
?>
<body class="help-page">
  <script nonce="<?= tylilo_e($cspNonce) ?>">document.documentElement.classList.add("js");</script>
  <a class="skip-link" href="#main">Skip to content</a>
  <header class="hero">
<?php require __DIR__ . '/includes/topbar.php'; ?>
  </header>

  <main id="main" tabindex="-1">
<?php if ($category === null): ?>
    <section class="band help-hero" aria-labelledby="help-heading">
      <div class="signal-inner">
        <p class="eyebrow">Help center</p>
        <h1 id="help-heading">How can we help?</h1>
        <p class="lede-quiet">Answers for clients and visitors of Tylilo, LLC: signing in, your account, messages, contacting us, consulting inquiries, feedback, and privacy.</p>
        <?= tylilo_help_search_form($query) ?>
        <div class="help-results-wrap" id="help-results-wrap"<?= $query === '' ? ' hidden' : '' ?>>
          <h2 class="help-results-title" id="help-results-title">Search results</h2>
          <p class="help-status" id="help-status" role="status" aria-live="polite"><?= tylilo_e(tylilo_help_status($query, $found)) ?></p>
          <div id="help-results"><?= tylilo_help_results_html($found) ?></div>
<?php if ($query !== '' && $found['results'] === []): ?>
          <p class="help-none">Try a different word, <a href="#topics">browse the topics</a> below, or <a href="/help/contact">contact us</a>.</p>
<?php endif; ?>
        </div>
      </div>
    </section>

    <section class="band band-soft" id="topics" aria-labelledby="topics-heading">
      <div class="signal-inner">
        <h2 id="topics-heading">Browse by topic</h2>
        <ul class="help-grid">
<?php foreach ($categories as $c): ?>
          <li class="help-card">
            <h3><a href="<?= tylilo_e(tylilo_help_url($c['slug'])) ?>"><?= tylilo_e($c['title']) ?></a></h3>
            <p><?= tylilo_e($c['summary']) ?></p>
            <p class="help-count"><?= tylilo_help_count($c) ?> <?= tylilo_help_count($c) === 1 ? 'article' : 'articles' ?></p>
          </li>
<?php endforeach; ?>
        </ul>
      </div>
    </section>

    <section class="band" aria-labelledby="popular-heading">
      <div class="signal-inner help-split">
        <div>
          <h2 id="popular-heading">Popular questions</h2>
          <ul class="help-popular">
<?php foreach (tylilo_help_popular() as $p): ?>
            <li><a href="<?= tylilo_e($p['url']) ?>"><?= tylilo_e($p['title']) ?></a><span class="help-result-meta"><?= tylilo_e($p['category']) ?></span></li>
<?php endforeach; ?>
          </ul>
        </div>
        <aside class="help-contact" aria-labelledby="still-heading">
          <h2 id="still-heading">Can’t find it?</h2>
          <p>Write to us and we will help. Clients can use Messages. Everyone can email <a href="mailto:contact@tylilo.com">contact@tylilo.com</a>.</p>
          <p><a class="btn" href="/help/contact">Ways to contact us</a></p>
        </aside>
      </div>
    </section>
<?php else: ?>
    <section class="band help-cat" aria-labelledby="help-heading">
      <div class="signal-inner">
        <nav class="help-crumbs" aria-label="Breadcrumb">
          <ol>
            <li><a href="/help">Help center</a></li>
            <li><span aria-current="page"><?= tylilo_e($category['title']) ?></span></li>
          </ol>
        </nav>
        <h1 id="help-heading"><?= tylilo_e($category['title']) ?></h1>
        <p class="lede-quiet"><?= tylilo_e($category['summary']) ?></p>
        <?= tylilo_help_search_form() ?>
        <div class="help-layout">
          <div class="help-side">
            <nav class="help-toc" aria-labelledby="toc-heading">
              <h2 id="toc-heading">In this topic</h2>
              <ul>
<?php foreach ($category['articles'] as $a): ?>
                <li><a href="#<?= tylilo_e($a['id']) ?>"><?= tylilo_e($a['title']) ?></a></li>
<?php endforeach; ?>
              </ul>
            </nav>
            <nav class="help-toc" aria-labelledby="topics-heading">
              <h2 id="topics-heading">All topics</h2>
              <ul>
<?php foreach ($categories as $c): ?>
                <li><a href="<?= tylilo_e(tylilo_help_url($c['slug'])) ?>"<?= $c['slug'] === $category['slug'] ? ' aria-current="page"' : '' ?>><?= tylilo_e($c['title']) ?></a></li>
<?php endforeach; ?>
              </ul>
            </nav>
          </div>
          <div class="help-articles">
<?php foreach ($category['articles'] as $a): ?>
            <article class="help-article" id="<?= tylilo_e($a['id']) ?>" aria-labelledby="<?= tylilo_e($a['id']) ?>-title">
              <h2 id="<?= tylilo_e($a['id']) ?>-title"><?= tylilo_e($a['title']) ?></h2>
              <?= $a['body'] ?>
            </article>
<?php endforeach; ?>
            <p class="help-reviewed">Last checked <?= tylilo_e($reviewed) ?>. Something out of date or missing? <a href="/help/contact">Tell us</a>.</p>
          </div>
        </div>
      </div>
    </section>
<?php endif; ?>
  </main>
  <script type="application/ld+json" nonce="<?= tylilo_e($cspNonce) ?>">
    <?php
    $crumbList = [];
    foreach ($helpCrumbs as $i => [$crumbName, $crumbUrl]) {
        $crumbList[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $crumbName, 'item' => $crumbUrl];
    }
    echo json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => $category === null ? 'CollectionPage' : 'WebPage',
                'name' => $category === null ? 'Help center' : $category['title'],
                'url' => $pageCanonical,
                'description' => $pageDescription,
                'dateModified' => TYLILO_HELP_REVIEWED,
                'inLanguage' => 'en-US',
                'isPartOf' => ['@type' => 'WebSite', 'name' => TYLILO_SITE_NAME, 'url' => TYLILO_URL . '/'],
                'publisher' => ['@type' => 'Organization', 'name' => TYLILO_LEGAL_NAME],
            ],
            ['@type' => 'BreadcrumbList', 'itemListElement' => $crumbList],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
    ?>
  </script>
<?php if ($category === null): ?>
  <script type="application/json" id="help-index" nonce="<?= tylilo_e($cspNonce) ?>"><?= json_encode(tylilo_help_index(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) ?></script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
