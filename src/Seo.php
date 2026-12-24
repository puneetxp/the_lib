<?php

declare(strict_types=1);

namespace The;

/**
 * What search engines and shared links read of a page: title, description, canonical address, Open
 * Graph and Twitter tags, JSON-LD (schema.org) and the sitemap. It works from the columns that
 * "additional": ["seo_full"] gives a model (compile-php 0.3.1) and from the sections of a page
 * (page_block rows with JSON in "value"), whatever components those are made with.
 */
final class Seo
{
    /** Columns with a text, and how long it may be. "noindex" is a switch. */
    private const TEXTS = ['meta_title' => 255, 'meta_description' => 1000, 'meta_image' => 255, 'canonical' => 255, 'json_ld' => 20000];
    private const JSON = JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * @param string $url https://example.com
     * @param string $image picture for pages without one of their own
     * @param array $business more of the schema.org Organization, or another "@type" such as LocalBusiness
     */
    public function __construct(
        private string $url,
        private string $name,
        private string $image = '',
        private array $business = [],
        private string $locale = 'en_IN',
        private string $twitter = '',
    ) {
        $this->url = rtrim($url, '/');
    }

    /** A full address, as other sites need it. */
    public function address(string $path): string
    {
        return preg_match('~^https?://~i', $path) ? $path : rtrim($this->url . '/' . ltrim($path, '/'), '/');
    }

    /**
     * What is written in the columns of a record; $standard (title, description) where nothing is.
     * image, canonical, noindex and json_ld are only given when they are written, so
     * Seo::written($row, $standard) + ['canonical' => "/$slug", 'image' => $photo] is the page.
     */
    public static function written(?array $row, array $standard): array
    {
        $text = fn (string $column) => trim((string) ($row[$column] ?? ''));
        return array_filter([
            'image' => $text('meta_image'),
            'canonical' => $text('canonical'),
            'noindex' => (int) ($row['noindex'] ?? 0) === 1,
            'json_ld' => self::nodes($text('json_ld')) ?? [],
        ]) + ['title' => $text('meta_title') ?: $standard['title'], 'description' => $text('meta_description') ?: $standard['description']];
    }

    /**
     * A page with its sections, ready for head(): what is written, else its own title and the first
     * longer text of its content or sections; their first picture and their questions.
     */
    public function page(array $page, array $sections = [], array $standard = []): array
    {
        $said = self::sections($sections);
        $path = '/' . ltrim((string) ($page['slug'] ?? ''), '/');
        $title = trim((string) ($page['title'] ?? '')) ?: $this->name;
        return self::written($page, $standard + [
            'title' => $title === $this->name ? $title : "$title | $this->name",
            'description' => self::plain((string) ($page['content'] ?? ''), 160) ?: self::plain($said['intro'], 160),
        ]) + ['canonical' => $path, 'image' => $said['image'], 'crumbs' => $path === '/' ? [] : [[$title, $path]], 'schema' => [self::faq($said['faq'])]];
    }

    /**
     * What sections say: intro (the first longer text), image (the first picture) and faq (every list
     * with "q" and "a", as [question, answer]). $sections: page_block rows; $words replaces placeholders.
     */
    public static function sections(array $sections, array $words = []): array
    {
        $found = ['intro' => '', 'image' => '', 'faq' => []];
        $text = fn (string $value) => self::plain(strtr($value, $words + ['**' => '']), 5000);
        $look = function (array $values) use (&$look, &$found, $text): void {
            if (is_string($values['q'] ?? null) && is_string($values['a'] ?? null)) {
                if (trim($values['q']) !== '' && trim($values['a']) !== '') {
                    $found['faq'][] = [$text($values['q']), $text($values['a'])];
                }
                return;
            }
            foreach ($values as $value) {
                if (is_array($value)) {
                    $look($value);
                } elseif (is_string($value) && preg_match('~^(?:/|https://)\S+\.(?:webp|jpe?g|png|avif)$~i', $value)) {
                    $found['image'] = $found['image'] ?: $value;
                } elseif (is_string($value) && $found['intro'] === '' && !preg_match('~^(?:/|#|https?:|tel:)\S*$~', $value) && mb_strlen($text($value)) >= 50) {
                    $found['intro'] = $text($value);
                }
            }
        };
        foreach ($sections as $section) {
            $value = $section['value'] ?? null;
            $value = is_array($value) ? $value : json_decode((string) $value, true);
            if (is_array($value) && (int) ($section['enable'] ?? 1) === 1) {
                $look($value);
            }
        }
        return $found;
    }

    /** HTML as one line of text, cut at a word. */
    public static function plain(string $html, int $max): string
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/[\s\x{A0}]+/u', ' ', $text));
        return mb_strlen($text) <= $max ? $text : preg_replace('/\s+\S*$/u', '', mb_substr($text, 0, $max)) . '…';
    }

    /** JSON-LD text as a list of things with an "@type"; null when it is not that. */
    private static function nodes(string $json): ?array
    {
        if ($json === '') {
            return [];
        }
        $data = json_decode($json, true, 32);
        $list = is_array($data) ? ($data['@graph'] ?? (array_is_list($data) ? $data : [$data])) : null;
        if (!is_array($list) || array_filter($list, fn ($node) => !is_array($node) || !is_string($node['@type'] ?? null))) {
            return null;
        }
        return array_values(array_map(fn ($node) => array_diff_key($node, ['@context' => 1]), $list));
    }

    /** Why the columns cannot be saved like this; null when they can. Call it before create and update. */
    public function problem(array $data): ?string
    {
        foreach (self::TEXTS as $column => $max) {
            $value = $data[$column] ?? '';
            if (!is_string($value) || mb_strlen($value) > $max) {
                return "The search setting \"$column\" is not valid or longer than $max characters.";
            }
            $data[$column] = trim($value);
        }
        return match (true) {
            preg_match('~^(?:(?:/(?!/)|https://)\S+)?$~D', $data['meta_image']) !== 1 => 'The sharing picture must start with / or https://.',
            preg_match('~^(?:(?:/(?!/)|' . preg_quote($this->url, '~') . '(?=/|$))\S*)?$~D', $data['canonical']) !== 1 => 'The main address must be one of this site: it starts with /.',
            self::nodes($data['json_ld']) === null => 'The JSON-LD is not valid: it must be JSON, and every part needs an "@type".',
            default => null,
        };
    }

    /**
     * The tags for <head>, without <title>. $data: title, description, canonical, and when there is one:
     * noindex, image, type (WebPage, ItemPage, CollectionPage, …), crumbs ([name, path] below Home),
     * schema (more JSON-LD) and json_ld (a type that is there already is changed by it).
     */
    public function head(array $data): string
    {
        $e = fn (?string $text) => htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $out = '<meta content="' . $e($data['description'] ?? '') . '" name="description">';
        if (!empty($data['noindex']) || ($data['canonical'] ?? '') === '') {
            return "$out\n<meta name=\"robots\" content=\"noindex\">";
        }
        $url = strtolower($this->address($data['canonical']));
        $picture = ($data['image'] ?? '') ?: $this->image;
        $image = $picture === '' ? '' : $this->address($picture);
        foreach ([
            ['name', 'robots', 'index, follow, max-image-preview:large'],
            ['property', 'og:type', ($data['type'] ?? '') === 'ItemPage' ? 'product' : 'website'],
            ['property', 'og:site_name', $this->name],
            ['property', 'og:locale', $this->locale],
            ['property', 'og:title', $data['title']],
            ['property', 'og:description', $data['description']],
            ['property', 'og:url', $url],
            ['property', 'og:image', $image],
            ['property', 'og:image:alt', $image === '' ? '' : $data['title']],
            ['name', 'twitter:card', $image === '' ? 'summary' : 'summary_large_image'],
            ['name', 'twitter:title', $data['title']],
            ['name', 'twitter:description', $data['description']],
            ['name', 'twitter:image', $image],
            ['name', 'twitter:site', $this->twitter],
        ] as [$kind, $name, $content]) {
            $out .= $content === '' ? '' : "\n<meta $kind=\"$name\" content=\"" . $e($content) . '">';
        }
        return "$out\n<link rel=\"canonical\" href=\"" . $e($url) . "\" />\n<script type=\"application/ld+json\">"
            . json_encode(['@context' => 'https://schema.org', '@graph' => $this->graph($data, $url, $image)], self::JSON) . '</script>';
    }

    private function graph(array $data, string $url, string $image): array
    {
        $id = $this->url . '/#business';
        $language = str_replace('_', '-', $this->locale);
        $graph = [
            array_filter(array_replace(['@type' => 'Organization', '@id' => $id, 'name' => $this->name, 'url' => $this->url], $this->business)),
            ['@type' => 'WebSite', '@id' => $this->url . '/#website', 'url' => $this->url, 'name' => $this->name, 'inLanguage' => $language, 'publisher' => ['@id' => $id]],
        ];
        $page = [
            '@type' => $data['type'] ?? 'WebPage', '@id' => "$url#webpage", 'url' => $url, 'name' => $data['title'], 'description' => $data['description'],
            'inLanguage' => $language, 'isPartOf' => ['@id' => $this->url . '/#website'], 'about' => ['@id' => $id],
        ] + ($image === '' ? [] : ['primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $image]]);
        if ($data['crumbs'] ?? []) {
            $page['breadcrumb'] = ['@id' => "$url#breadcrumb"];
            $graph[] = ['@type' => 'BreadcrumbList', '@id' => "$url#breadcrumb", 'itemListElement' => $this->positions([['Home', '/'], ...$data['crumbs']], 'item')];
        }
        $graph = [...$graph, $page, ...array_values(array_filter($data['schema'] ?? []))];
        foreach ($data['json_ld'] ?? [] as $node) {
            $at = array_search($node['@type'], array_column($graph, '@type'), true);
            if ($at === false) {
                $graph[] = $node;
            } else {
                $graph[$at] = array_replace($graph[$at], $node);
            }
        }
        return $graph;
    }

    private function positions(array $rows, string $key): array
    {
        return array_map(fn ($i, $row) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => trim($row[0]), $key => strtolower($this->address($row[1]))], array_keys($rows), $rows);
    }

    /** For "schema": the things a page lists, as [name, path]. */
    public function listed(array $rows): ?array
    {
        return $rows ? ['@type' => 'ItemList', 'numberOfItems' => count($rows), 'itemListElement' => $this->positions($rows, 'url')] : null;
    }

    /** For "schema": questions as [question, answer]. */
    public static function faq(array $rows): ?array
    {
        return $rows ? ['@type' => 'FAQPage', 'mainEntity' => array_map(fn ($row) => [
            '@type' => 'Question', 'name' => $row[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $row[1]],
        ], $rows)] : null;
    }

    /**
     * sitemap.xml. $entries: path, changed (a time or null), priority ('0.8' or null) and row (the record,
     * so that one with "noindex" or another main address is left out).
     */
    public function sitemap(array $entries): string
    {
        $xml = '';
        foreach ($entries as $entry) {
            $row = $entry['row'] ?? [];
            $address = strtolower($this->address($entry['path']));
            $main = trim((string) ($row['canonical'] ?? ''));
            if ((int) ($row['noindex'] ?? 0) === 1 || ($main !== '' && strcasecmp($this->address($main), $address) !== 0)) {
                continue;
            }
            $changed = $entry['changed'] ?? null;
            $changed = is_string($changed) ? strtotime($changed) : $changed;
            $xml .= "  <url>\n    <loc>" . htmlspecialchars($address, ENT_QUOTES | ENT_XML1, 'UTF-8') . "</loc>\n"
                . ($changed ? '    <lastmod>' . date('c', $changed) . "</lastmod>\n" : '')
                . (isset($entry['priority']) ? "    <priority>{$entry['priority']}</priority>\n" : '') . "  </url>\n";
        }
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n$xml</urlset>\n";
    }
}
