<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

/**
 * The start page carries the answers behind its first picture; every other page stays a plain shell.
 */
final class InitialDataTest extends ApiTestCase
{
    public function testStartPageEmbedsTheAnswersOfTheApi(): void
    {
        $this->world();
        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $script = $crawler->filter('script#initial-data');
        static::assertCount(1, $script);
        static::assertSame('application/json', $script->attr('type'));
        // html() keeps the raw text: nothing in it may end the script element
        $json = $script->html();
        static::assertStringNotContainsString('<', $json);

        /** @var array<string, array<string, mixed>> $embedded */
        $embedded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        static::assertSame(['/api/summary', '/api/solar-share', '/api/meta'], array_keys($embedded));
        foreach ($embedded as $url => $data) {
            static::assertSame($this->get($url), $data, $url);
        }
    }

    public function testOtherPagesEmbedNothing(): void
    {
        $this->world(withEstimates: false);
        foreach (['/netz', '/methodik', '/widget', '/kiosk'] as $path) {
            $crawler = $this->client->request('GET', $path);
            self::assertResponseIsSuccessful();
            static::assertCount(0, $crawler->filter('script#initial-data'), $path);
        }
    }
}
