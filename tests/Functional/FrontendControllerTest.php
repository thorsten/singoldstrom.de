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
        yield 'home' => ['/', 'Singoldstrom – Sonnenstrom in Schwabmünchen'];
        yield 'about' => ['/ueber', 'Über das Projekt – Singoldstrom'];
        yield 'methodology' => ['/methodik', 'Methodik – Singoldstrom'];
        yield 'charging' => ['/ladesaeulen', 'Ladesäulen – Singoldstrom'];
        yield 'plants' => ['/karte', 'Anlagenkarte – Singoldstrom'];
        yield 'imprint' => ['/impressum', 'Impressum – Singoldstrom'];
        yield 'privacy' => ['/datenschutz', 'Datenschutz – Singoldstrom'];
        yield 'scenario' => ['/szenario', 'Gedankenspiel: mehr Sonne, mehr Speicher – Singoldstrom'];
        yield 'my-unit' => ['/meine-anlage', 'Meine Anlage fehlt? – Singoldstrom'];
        yield 'data' => ['/daten', 'Daten – Singoldstrom'];
        yield 'status' => ['/status', 'Status – Singoldstrom'];
        yield 'records' => ['/rekorde', 'Rekorde – Singoldstrom'];
        yield 'review' => ['/rueckblick', 'Jahresrückblick – Singoldstrom'];
        yield 'review-year' => ['/rueckblick/2025', 'Jahresrückblick – Singoldstrom'];
        yield 'grid' => ['/netz', 'Stromnetz – Singoldstrom'];
        yield 'developer' => ['/entwickler', 'API und Home Assistant – Singoldstrom'];
        yield 'embed' => ['/einbetten', 'Einbetten und Kiosk – Singoldstrom'];
    }

    #[DataProvider('pages')]
    public function testRendersShell(string $path, string $title): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $path);

        self::assertResponseIsSuccessful();
        static::assertSame($title, $crawler->filter('title')->text());
        static::assertSame('de', $crawler->filter('html')->attr('lang'));
        static::assertCount(1, $crawler->filter('#app'));
        // Inline script sets the theme before first paint
        static::assertStringContainsString('singoldstrom-theme', (string) $client->getResponse()->getContent());
        static::assertStringContainsString('public', (string) $client->getResponse()->headers->get('Cache-Control'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function barePages(): iterable
    {
        yield 'widget' => ['/widget', 'Sonnenstrom in Schwabmünchen – Singoldstrom'];
        yield 'kiosk' => ['/kiosk', 'Kiosk – Singoldstrom'];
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
            'http://localhost/og-image.png',
            $crawler->filter('meta[property="og:image"]')->attr('content'),
        );
        static::assertSame('http://localhost/ueber', $crawler->filter('meta[property="og:url"]')->attr('content'));
        static::assertSame(
            'Über das Projekt – Singoldstrom',
            $crawler->filter('meta[property="og:title"]')->attr('content'),
        );
        static::assertSame('summary_large_image', $crawler->filter('meta[name="twitter:card"]')->attr('content'));
        static::assertCount(1, $crawler->filter('link[rel="icon"][href="/favicon.svg"]'));
        static::assertFileExists(__DIR__ . '/../../public/og-image.png');
        static::assertFileExists(__DIR__ . '/../../public/apple-touch-icon.png');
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
