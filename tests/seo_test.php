<?php
// The\Seo: tags, JSON-LD, sections, checks and sitemap. Needs no database.  php tests/seo_test.php
require __DIR__ . '/../src/Seo.php';

use The\Seo;

$failed = 0;
function check(string $name, mixed $expected, mixed $got): void
{
    global $failed;
    $failed += $expected === $got ? 0 : 1;
    echo ($expected === $got ? 'PASS' : 'FAIL') . " | $name" . ($expected === $got ? '' : ' | expected ' . json_encode($expected) . ' | got ' . json_encode($got)) . "\n";
}
$site = new Seo('https://shop.test/', 'Shop', '/logo.png', ['@type' => 'LocalBusiness', 'telephone' => '+911234567890'], twitter: '@shop');
$nodes = fn (string $head) => preg_match('~ld\+json">(.*?)</script>~s', $head, $m) ? array_column(json_decode($m[1], true)['@graph'], null, '@type') : [];
$tag = fn (string $head, string $name) => preg_match('~"' . preg_quote($name) . '" content="([^"]*)"~', $head, $m) ? html_entity_decode($m[1]) : null;

$sections = [
    ['component' => 'hero', 'enable' => 1, 'value' => json_encode(['headline' => 'Coolers', 'subtext' => 'We bring big air coolers to offices and pick them up after the summer.', 'image' => '/cooler.webp'])],
    ['component' => 'mine', 'enable' => 1, 'value' => ['rows' => [['q' => 'How **long**?', 'a' => 'One season </script>'], ['q' => '', 'a' => 'x']]]],
    ['component' => 'off', 'enable' => 0, 'value' => ['rows' => [['q' => 'Hidden?', 'a' => 'Yes']]]],
];
$row = ['slug' => 'coolers', 'title' => 'Coolers', 'content' => ''];
$page = $site->page($row, $sections);
$head = $site->head($page);
check('a page of sections: title, description and picture from them', ['Coolers | Shop', 'We bring big air coolers to offices and pick them up after the summer.', 'https://shop.test/cooler.webp', 'https://shop.test/coolers'],
    [$page['title'], $tag($head, 'og:description'), $tag($head, 'og:image'), $tag($head, 'og:url')]);
check('questions of any component, not of one switched off', [['How long?', 'One season']], array_map(fn ($q) => [$q['name'], $q['acceptedAnswer']['text']], $nodes($head)['FAQPage']['mainEntity']));
check('business, website, page and breadcrumb', ['LocalBusiness', 'WebSite', 'BreadcrumbList', 'WebPage', 'FAQPage'], array_keys($nodes($head)));
check('one canonical link', 1, substr_count($head, '<link rel="canonical" href="https://shop.test/coolers"'));

$own = $site->page($row + ['meta_title' => 'Mine "x"', 'meta_description' => 'Words', 'meta_image' => '/own.jpg', 'canonical' => '/all', 'json_ld' => '{"@context":"x","@type":"WebSite","name":"</script>"}'], $sections);
$head = $site->head($own);
check('what is written comes first', ['Mine "x"', 'Words', 'https://shop.test/own.jpg', 'https://shop.test/all'], [$tag($head, 'og:title'), $tag($head, 'og:description'), $tag($head, 'og:image'), $tag($head, 'og:url')]);
check('own JSON-LD changes a type and cannot end the script', ['</script>', 'https://shop.test/#website', 1], [$nodes($head)['WebSite']['name'], $nodes($head)['WebSite']['@id'], substr_count($head, '</script>')]);
$hidden = $site->head($site->page($row + ['noindex' => 1]));
check('noindex: no canonical, sharing tags or JSON-LD', [true, false, false], [str_contains($hidden, 'content="noindex"'), str_contains($hidden, 'canonical'), str_contains($hidden, 'og:')]);
check('home has no breadcrumb', false, isset($nodes($site->head($site->page(['slug' => '', 'title' => 'Shop'])))['BreadcrumbList']));

$ok = fn (array $data) => $site->problem($data) === null;
check('good settings', [true, true, true, true], [$ok([]), $ok(['canonical' => '/a', 'meta_image' => 'https://x.test/a.jpg', 'json_ld' => '[{"@type":"Thing"}]']), $ok(['canonical' => 'https://shop.test/a']), $ok(['meta_title' => null])]);
check('wrong settings', array_fill(0, 7, false), array_map($ok, [['canonical' => '//evil.test'], ['canonical' => 'https://shop.test.evil.test/'], ['meta_image' => 'javascript:x'], ['json_ld' => '{'], ['json_ld' => '{"name":"x"}'], ['meta_title' => str_repeat('a', 256)], ['meta_title' => ['x']]]));

$map = $site->sitemap([['path' => '/', 'priority' => '1'], ['path' => '/A&b', 'changed' => '2026-01-02 00:00:00'], ['path' => '/hidden', 'row' => ['noindex' => 1]], ['path' => '/copy', 'row' => ['canonical' => '/a']], ['path' => '/self', 'row' => ['canonical' => '/self']]]);
check('sitemap without hidden pages and copies', ['https://shop.test', 'https://shop.test/a&b', 'https://shop.test/self'], array_map(strval(...), iterator_to_array(simplexml_load_string($map)->xpath('//*[local-name()="loc"]'))));
exit($failed ? 1 : 0);
