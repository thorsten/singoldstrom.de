<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Enum\ImportStatus;
use App\Import\ImportFinishedEvent;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Mails the admin about failed imports (immediately) and stale data (at most every six hours per problem).
 */
final readonly class AdminNotifier
{
    private const int THROTTLE_SECONDS = 6 * 3600;

    public function __construct(
        private MailerInterface $mailer,
        #[Autowire(service: 'cache.monitoring')]
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire(env: 'ADMIN_EMAIL')]
        private string $adminEmail,
        #[Autowire(env: 'MAILER_FROM')]
        private string $from,
    ) {}

    #[AsEventListener]
    public function onImportFinished(ImportFinishedEvent $event): void
    {
        $run = $event->run;
        if (ImportStatus::Failed !== $run->status) {
            return;
        }

        $this->send(
            'import-failed-' . $run->type->value,
            sprintf('SingoldStrom: Import %s fehlgeschlagen', $run->type->value),
            sprintf(
                "Der Import %s vom %s ist fehlgeschlagen:\n\n%s",
                $run->type->value,
                $run->startedAt->format('d.m.Y H:i') . ' UTC',
                (string) $run->message,
            ),
        );
    }

    /**
     * @param list<string> $problems
     */
    public function notifyStale(array $problems): void
    {
        if ([] === $problems) {
            return;
        }

        $this->send(
            'stale-' . md5(implode('|', $problems)),
            'SingoldStrom: Daten veraltet',
            "Auf dem Dashboard steht gerade „Daten veraltet“:\n\n- " . implode("\n- ", $problems),
        );
    }

    private function send(string $key, string $subject, string $text): void
    {
        $item = $this->cache->getItem('admin-notifier-' . $key);
        if ($item->isHit() || '' === $this->adminEmail) {
            return;
        }

        try {
            $this->mailer->send(
                new Email()
                    ->from($this->from)
                    ->to($this->adminEmail)
                    ->subject($subject)
                    ->text($text),
            );
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('Admin notification failed: ' . $exception->getMessage());

            return;
        }

        $item->set($this->clock->now()->getTimestamp());
        $item->expiresAfter(self::THROTTLE_SECONDS);
        $this->cache->save($item);
    }
}
