<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

final class CalendarApiTest extends ApiTestCase
{
    private function ics(): string
    {
        $this->client->request('GET', '/api/best-times.ics');
        static::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    public function testTodayAndTomorrowAsEvents(): void
    {
        $this->world(); // world() fetches grid signals via the irradiance cron, see BestTimesApiTest

        $ics = $this->ics();

        static::assertResponseHeaderSame('Content-Type', 'text/calendar; charset=utf-8');
        static::assertResponseHeaderSame('Cache-Control', 'max-age=1800, public');
        static::assertSame(2, substr_count($ics, 'BEGIN:VEVENT'));
        static::assertStringContainsString('UID:20261217-best-time@singoldstrom.de', $ics);
        static::assertStringContainsString('UID:20261218-best-time@singoldstrom.de', $ics);
        static::assertStringContainsString('#beste-zeit', $ics);
    }

    public function testNoEventsWithoutPrices(): void
    {
        $this->world(withEstimates: false);

        static::assertStringNotContainsString('BEGIN:VEVENT', $this->ics());
    }
}
