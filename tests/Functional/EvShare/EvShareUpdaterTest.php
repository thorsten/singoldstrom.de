<?php

declare(strict_types=1);

namespace App\Tests\Functional\EvShare;

use App\Entity\EvShare;
use App\Enum\ImportStatus;
use App\EvShare\EvShareUpdater;
use App\EvShare\KbaEvShareClient;
use App\Repository\EvShareRepository;
use App\Repository\ImportRunRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class EvShareUpdaterTest extends KernelTestCase
{
    public static function fixtureResponse(): MockResponse
    {
        return new MockResponse((string) file_get_contents(__DIR__ . '/../../Fixtures/kba/ev-share.json'));
    }

    /**
     * @param list<MockResponse> $responses answered in order; default: the fixture for every call
     */
    public static function mockKba(array $responses = []): void
    {
        static::getContainer()->set(
            KbaEvShareClient::class,
            new KbaEvShareClient(
                new MockHttpClient(
                    [] === $responses ? static fn(): MockResponse => self::fixtureResponse() : $responses,
                ),
                'https://example.test/query',
            ),
        );
    }

    private static function updater(): EvShareUpdater
    {
        $updater = static::getContainer()->get(EvShareUpdater::class);
        static::assertInstanceOf(EvShareUpdater::class, $updater);

        return $updater;
    }

    /**
     * @return list<EvShare>
     */
    private static function rows(): array
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->clear();

        return $em->getRepository(EvShare::class)->findBy([], ['ags' => 'ASC', 'period' => 'ASC']);
    }

    public function testUpsertsRowsAndRecordsTheRun(): void
    {
        static::bootKernel();
        self::mockKba();

        $run = self::updater()->update();
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertSame(3, $run->rowCount);

        $run = self::updater()->update();
        static::assertSame(ImportStatus::Success, $run->status);
        $rows = self::rows();
        static::assertCount(3, $rows);
        static::assertSame('09772125', $rows[0]->ags);
        static::assertSame('2026-07-01', $rows[0]->period->format('Y-m-d'));
        static::assertSame(7.1, $rows[0]->sharePercent);
    }

    public function testFailureKeepsExistingRows(): void
    {
        static::bootKernel();
        self::mockKba([self::fixtureResponse(), new JsonMockResponse(['error' => ['message' => 'down']])]);
        self::updater()->update();
        $run = self::updater()->update();

        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringContainsString('down', (string) $run->message);
        static::assertCount(3, self::rows());
    }

    public function testWarnsAboutMissingOrRenamedMunicipalities(): void
    {
        static::bootKernel();
        self::mockKba([new JsonMockResponse([
            'features' => [
                ['attributes' => [
                    'AGS' => '09772200',
                    'Gemeinde' => 'Schwabmünchen, Stadt',
                    'Berichtszeitpunkt' => '2026.10',
                    'Pkw_Elektro_Anteil' => 8.2,
                ]],
            ],
        ])]);

        $run = self::updater()->update();

        static::assertSame(ImportStatus::Success, $run->status);
        static::assertStringContainsString('no rows for 09772125', (string) $run->message);
        static::assertStringContainsString(
            '09772200 is "Schwabmünchen, Stadt", expected "Schwabmünchen"',
            (string) $run->message,
        );
    }

    public function testAnswerWithoutUsableRowsFailsAndKeepsRows(): void
    {
        static::bootKernel();
        self::mockKba([
            self::fixtureResponse(),
            new JsonMockResponse([
                'features' => [
                    ['attributes' => [
                        'AGS' => '09772200',
                        'Gemeinde' => 'Schwabmünchen',
                        'Berichtszeitpunkt' => '2026.10',
                        'Pkw_Elektro_Anteil' => null,
                        'ZS_Pkw_Elektro_Anteil' => '.',
                    ]],
                ],
            ]),
        ]);
        self::updater()->update();
        $run = self::updater()->update();

        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringContainsString('no rows for 09772200', (string) $run->message);
        static::assertCount(3, self::rows());
    }

    public function testInvalidConfiguredAgsFailsTheRun(): void
    {
        static::bootKernel();
        static::getContainer()->set(EvShareUpdater::class, new EvShareUpdater(
            self::kbaClient(),
            self::service(EvShareRepository::class),
            self::service(ImportRunRepository::class),
            self::service(EntityManagerInterface::class),
            self::service(EventDispatcherInterface::class),
            self::service(ClockInterface::class),
            [['ags' => '9772200', 'name' => 'Schwabmünchen']],
        ));

        $run = self::updater()->update();

        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringContainsString('Invalid AGS', (string) $run->message);
    }

    private static function kbaClient(): KbaEvShareClient
    {
        return new KbaEvShareClient(new MockHttpClient(), 'https://example.test/query');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = static::getContainer()->get($class);
        static::assertInstanceOf($class, $service);

        return $service;
    }
}
