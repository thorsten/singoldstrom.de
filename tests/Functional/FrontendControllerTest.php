<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FrontendControllerTest extends WebTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        yield 'home' => ['/', 'SingoldStrom – Sonnenstrom in Schwabmünchen'];
        yield 'about' => ['/ueber', 'Über das Projekt – SingoldStrom'];
        yield 'methodology' => ['/methodik', 'Methodik – SingoldStrom'];
        yield 'charging' => ['/ladesaeulen', 'Ladesäulen – SingoldStrom'];
        yield 'plants' => ['/karte', 'Anlagenkarte – SingoldStrom'];
        yield 'imprint' => ['/impressum', 'Impressum – SingoldStrom'];
        yield 'privacy' => ['/datenschutz', 'Datenschutz – SingoldStrom'];
        yield 'scenario' => ['/szenario', 'Gedankenspiel: mehr Sonne, mehr Speicher – SingoldStrom'];
        yield 'my-unit' => ['/meine-anlage', 'Meine Anlage fehlt? – SingoldStrom'];
        yield 'data' => ['/daten', 'Daten – SingoldStrom'];
        yield 'status' => ['/status', 'Status – SingoldStrom'];
        yield 'records' => ['/rekorde', 'Rekorde – SingoldStrom'];
        yield 'review' => ['/rueckblick', 'Jahresrückblick – SingoldStrom'];
        yield 'review-year' => ['/rueckblick/2025', 'Jahresrückblick – SingoldStrom'];
        yield 'review-month' => ['/rueckblick/2026/11', 'Monatsbericht – SingoldStrom'];
        yield 'grid' => ['/netz', 'Stromnetz – SingoldStrom'];
        yield 'developer' => ['/entwickler', 'API und Home Assistant – SingoldStrom'];
        yield 'embed' => ['/einbetten', 'Einbetten und Kiosk – SingoldStrom'];
    }

    #[DataProvider('pages')]
    public function testRendersShell(string $path, string $title): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $path);

        self::assertResponseIsSuccessful();
        static::assertSame($title, $crawler->filter('title')->text());
        static::assertSame('de', $crawler->filter('html')->attr('lang'));
        // Centre of the maps, from app.city.latitude and app.city.longitude
        static::assertSame('48.1789,10.7578', $crawler->filter('html')->attr('data-center'));
        static::assertCount(1, $crawler->filter('#app'));
        // Inline script sets the theme before first paint
        static::assertStringContainsString('singoldstrom-theme', (string) $client->getResponse()->getContent());
        static::assertStringContainsString('public', (string) $client->getResponse()->headers->get('Cache-Control'));
        // The preview image of the page exists
        $image = (string) parse_url(
            (string) $crawler->filter('meta[property="og:image"]')->attr('content'),
            PHP_URL_PATH,
        );
        static::assertFileExists(__DIR__ . '/../../public' . $image);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function barePages(): iterable
    {
        yield 'widget' => ['/widget', 'Sonnenstrom in Schwabmünchen – SingoldStrom'];
        yield 'kiosk' => ['/kiosk', 'Kiosk – SingoldStrom'];
    }

    #[DataProvider('barePages')]
    public function testBarePagesAreNotIndexedNotInstallableAndDoNotReadTheStorage(string $path, string $title): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $path . '?theme=dunkel');
        $html = (string) $client->getResponse()->getContent();

        self::assertResponseIsSuccessful();
        static::assertSame($title, $crawler->filter('title')->text());
        static::assertCount(1, $crawler->filter('#app'));
        static::assertSame('noindex', $crawler->filter('meta[name="robots"]')->attr('content'));
        static::assertCount(0, $crawler->filter('link[rel="manifest"]'));
        static::assertCount(0, $crawler->filter('meta[name="mobile-web-app-capable"]'));
        // Inside a foreign page the storage may be blocked: the theme comes from the address only
        static::assertStringNotContainsString('localStorage', $html);
        static::assertStringContainsString("get('theme')", $html);
        static::assertStringContainsString('dunkel', $html);
        // The canonical address carries no parameters
        static::assertSame('http://localhost' . $path, $crawler->filter('link[rel="canonical"]')->attr('href'));
    }

    public function testNormalPagesStayIndexableAndInstallable(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/einbetten');

        static::assertCount(0, $crawler->filter('meta[name="robots"]'));
        static::assertCount(1, $crawler->filter('link[rel="manifest"]'));
    }

    public function testHasSocialMetaTagsAndIcons(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/ueber');

        static::assertSame(
            'http://localhost/og/about.png',
            $crawler->filter('meta[property="og:image"]')->attr('content'),
        );
        static::assertSame(
            'Über das Projekt – SingoldStrom',
            $crawler->filter('meta[property="og:image:alt"]')->attr('content'),
        );
        static::assertSame('http://localhost/ueber', $crawler->filter('meta[property="og:url"]')->attr('content'));
        static::assertSame(
            'Über das Projekt – SingoldStrom',
            $crawler->filter('meta[property="og:title"]')->attr('content'),
        );
        static::assertSame('summary_large_image', $crawler->filter('meta[name="twitter:card"]')->attr('content'));
        static::assertCount(1, $crawler->filter('link[rel="icon"][href="/favicon.svg"]'));
        static::assertFileExists(__DIR__ . '/../../public/og-image.png');
        static::assertFileExists(__DIR__ . '/../../public/apple-touch-icon.png');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function generalImagePages(): iterable
    {
        yield 'home' => ['/', '/og-image.png'];
        yield 'widget' => ['/widget', '/og-image.png'];
        yield 'review year' => ['/rueckblick/2025', '/og/review.png'];
        yield 'review month' => ['/rueckblick/2026/11', '/og/review.png'];
    }

    #[DataProvider('generalImagePages')]
    public function testPreviewImageOfSpecialPages(string $path, string $image): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $path);

        static::assertSame('http://localhost' . $image, $crawler->filter('meta[property="og:image"]')->attr('content'));
    }

    public function testPreviewImagesMatchTheirTemplateTexts(): void
    {
        /** @var array<string, array{title: string, text: string}> $texts */
        $texts = json_decode(
            (string) file_get_contents(__DIR__ . '/../../frontend/og/pages.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $files = glob(__DIR__ . '/../../public/og/*.png');
        static::assertIsArray($files);
        $images = array_map(static fn(string $file): string => basename($file, '.png'), $files);
        $names = array_keys($texts);
        sort($names);
        sort($images);

        static::assertSame($names, $images);
    }

    public function testSitemapListsTheIndexablePages(): void
    {
        $client = static::createClient();
        $client->request('GET', '/sitemap.xml');
        $xml = (string) $client->getResponse()->getContent();

        self::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'application/xml; charset=UTF-8');
        static::assertStringContainsString('public', (string) $client->getResponse()->headers->get('Cache-Control'));
        $document = simplexml_load_string($xml);
        static::assertNotFalse($document);
        $locations = [];
        foreach ($document->url as $url) {
            $locations[] = (string) $url->loc;
        }
        static::assertContains('http://localhost/', $locations);
        static::assertContains('http://localhost/methodik', $locations);
        static::assertContains('http://localhost/rueckblick', $locations);
        static::assertCount(16, $locations);
        static::assertNotContains('http://localhost/widget', $locations);
        static::assertNotContains('http://localhost/kiosk', $locations);
        static::assertStringNotContainsString('{', $xml);
        static::assertStringNotContainsString('/api', $xml);
    }

    public function testRobotsFileNamesTheSitemap(): void
    {
        $robots = (string) file_get_contents(__DIR__ . '/../../public/robots.txt');

        static::assertStringContainsString('Sitemap: https://singoldstrom.de/sitemap.xml', $robots);
        static::assertStringContainsString('Disallow: /api/internal/', $robots);
    }

    public function testDoesNotLoadExternalResources(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        $content = (string) $client->getResponse()->getContent();
        static::assertStringNotContainsString('fonts.googleapis', $content);
        static::assertStringNotContainsString('https://cdn', $content);
    }

    public function testEasyLanguagePageIsGone(): void
    {
        $client = static::createClient();
        $client->request('GET', '/leichte-sprache');

        static::assertResponseStatusCodeSame(404);
    }
}
