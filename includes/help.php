<?php

declare(strict_types=1);

/*
 * Help center helpers: lookups, the search index, and the search itself.
 * Content lives in includes/help-content.php. The same ranking runs in
 * assets/js/help.js for live search, so keep the two in step.
 */

if (!defined('TYLILO_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/help-content.php';

/** Words ignored in a search when other words remain. Mirrors help.js. */
const TYLILO_HELP_STOPWORDS = ['a', 'an', 'the', 'i', 'my', 'me', 'do', 'does', 'how', 'can', 'to', 'is', 'in', 'of', 'for', 'and', 'or', 'on', 'it', 'we', 'you', 'your', 'what', 'where', 'why', 'with', 'about', 'when', 'from', 'this', 'that'];

function tylilo_help_category(string $slug): ?array
{
    foreach (tylilo_help_categories() as $category) {
        if ($category['slug'] === $slug) {
            return $category;
        }
    }

    return null;
}

function tylilo_help_url(string $slug = '', string $article = ''): string
{
    return '/help' . ($slug !== '' ? '/' . $slug : '') . ($article !== '' ? '#' . $article : '');
}

function tylilo_help_plain(string $html): string
{
    $text = strip_tags(str_replace(['</p>', '</li>', '<br>'], ' ', $html));
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    return trim((string) preg_replace('/\s+/u', ' ', $text));
}

/** Lower-case words with apostrophes removed, so “can’t” and “cant” match. */
function tylilo_help_words(string $text): array
{
    $text = mb_strtolower($text, 'UTF-8');
    $text = str_replace(["’", "'"], '', $text);
    $parts = preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY);

    return is_array($parts) ? $parts : [];
}

/**
 * The flat list every search runs over.
 *
 * @return list<array{title: string, category: string, url: string, summary: string, keywords: string, text: string}>
 */
function tylilo_help_index(): array
{
    $rows = [];
    foreach (tylilo_help_categories() as $category) {
        foreach ($category['articles'] as $article) {
            $rows[] = [
                'title' => $article['title'],
                'category' => $category['title'],
                'url' => tylilo_help_url($category['slug'], $article['id']),
                'summary' => $article['summary'],
                'keywords' => $article['keywords'],
                'text' => tylilo_help_plain($article['body']),
            ];
        }
    }

    return $rows;
}

/**
 * Search the index. Every word must start a word in the title, keywords,
 * summary, category, or text (all words, "strict"). When nothing matches,
 * the best ten articles that match at least half of the words are returned
 * instead ("partial").
 *
 * @return array{mode: string, results: list<array<string, mixed>>}
 */
function tylilo_help_search(string $query): array
{
    $words = tylilo_help_words($query);
    $kept = array_values(array_filter($words, static fn (string $w): bool => !in_array($w, TYLILO_HELP_STOPWORDS, true)));
    $words = $kept !== [] ? $kept : $words;
    $words = array_slice(array_values(array_unique($words)), 0, 8);
    if ($words === []) {
        return ['mode' => 'empty', 'results' => []];
    }

    $weights = [['title', 8], ['keywords', 5], ['summary', 3], ['category', 2], ['text', 1]];
    $scored = [];
    foreach (tylilo_help_index() as $row) {
        $fieldWords = [];
        foreach ($weights as [$field]) {
            $fieldWords[$field] = tylilo_help_words($row[$field]);
        }
        $total = 0;
        $matched = 0;
        foreach ($words as $word) {
            $best = 0;
            foreach ($weights as [$field, $weight]) {
                foreach ($fieldWords[$field] as $candidate) {
                    if (str_starts_with($candidate, $word)) {
                        $best = max($best, $weight);
                        break;
                    }
                }
            }
            if ($best > 0) {
                $matched++;
                $total += $best;
            }
        }
        if ($matched > 0) {
            $scored[] = ['row' => $row, 'score' => $total, 'matched' => $matched, 'all' => $matched === count($words)];
        }
    }

    $strict = array_values(array_filter($scored, static fn (array $s): bool => $s['all']));
    // Partial matches must have at least half of the words, and only the best ten are shown.
    $half = (int) ceil(count($words) / 2);
    $partial = array_values(array_filter($scored, static fn (array $s): bool => $s['matched'] >= $half));
    $pool = $strict !== [] ? $strict : $partial;
    usort($pool, static fn (array $a, array $b): int => [$b['score'], $a['row']['title']] <=> [$a['score'], $b['row']['title']]);
    if ($strict === []) {
        $pool = array_slice($pool, 0, 10);
    }

    return [
        'mode' => $strict !== [] ? 'strict' : ($pool !== [] ? 'partial' : 'none'),
        'results' => array_map(static fn (array $s): array => $s['row'], $pool),
    ];
}

/** Count line for the results region, for example “3 results for “reset”.” */
function tylilo_help_status(string $query, array $found): string
{
    $n = count($found['results']);
    if ($found['mode'] === 'empty') {
        return '';
    }
    if ($n === 0) {
        return 'No results for “' . $query . '”.';
    }
    $line = $n . ($n === 1 ? ' result' : ' results') . ' for “' . $query . '”.';

    return $found['mode'] === 'partial' ? $line . ' No article has every word, so these match some of them.' : $line;
}

/** The result list as HTML (also the no-JavaScript results page). */
function tylilo_help_results_html(array $found): string
{
    if ($found['results'] === []) {
        return '';
    }
    $html = '<ol class="help-results">';
    foreach ($found['results'] as $row) {
        $html .= '<li><p class="help-result-title"><a href="' . tylilo_e($row['url']) . '">' . tylilo_e($row['title']) . '</a></p>'
            . '<p class="help-result-meta">' . tylilo_e($row['category']) . '</p>'
            . '<p>' . tylilo_e($row['summary']) . '</p></li>';
    }

    return $html . '</ol>';
}

/** The search form. The same markup is used on every help page. */
function tylilo_help_search_form(string $query = '', string $id = 'help-q'): string
{
    return '<form class="help-search" role="search" action="/help" method="get" data-help-search>'
        . '<label for="' . tylilo_e($id) . '">Search the help center</label>'
        . '<div class="help-search-row">'
        . '<input id="' . tylilo_e($id) . '" name="q" type="search" value="' . tylilo_e($query) . '" maxlength="100" autocomplete="off" spellcheck="false" enterkeyhint="search" aria-describedby="help-search-hint">'
        . '<button class="btn send" type="submit">Search</button>'
        . '</div>'
        . '<p class="help-search-hint" id="help-search-hint">Search by a word or two, such as “password”, “messages”, or “inquiry”.</p>'
        . '</form>';
}

/** Total articles in a category, for the cards. */
function tylilo_help_count(array $category): int
{
    return count($category['articles']);
}

/** The articles shown first on /help. */
function tylilo_help_popular(): array
{
    $ids = [
        ['signing-in', 'sign-in'],
        ['signing-in', 'forgot-password'],
        ['messages', 'send-a-message'],
        ['contact', 'footer-contact-link'],
        ['inquiries', 'the-steps'],
        ['feedback', 'send-feedback'],
    ];
    $out = [];
    foreach ($ids as [$slug, $articleId]) {
        $category = tylilo_help_category($slug);
        foreach ($category['articles'] ?? [] as $article) {
            if ($article['id'] === $articleId) {
                $out[] = ['title' => $article['title'], 'summary' => $article['summary'], 'url' => tylilo_help_url($slug, $articleId), 'category' => $category['title']];
            }
        }
    }

    return $out;
}

function tylilo_help_reviewed_label(): string
{
    $time = strtotime(TYLILO_HELP_REVIEWED . ' 12:00:00 UTC');

    return $time !== false ? gmdate('F j, Y', $time) : TYLILO_HELP_REVIEWED;
}
