<?php

declare(strict_types=1);

namespace App\Api;

use App\Security\InternalTokenSubscriber;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The public API is open data: every GET answer under /api may be read from any origin. Internal endpoints
 * (/api/internal/*) and pages never get the header.
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
final readonly class CorsListener
{
    public function __invoke(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $path = InternalTokenSubscriber::decodedPath($request);
        if (
            !$event->isMainRequest()
            || !$request->isMethod('GET')
            || !str_starts_with($path, '/api/')
            || str_starts_with($path, rtrim(InternalTokenSubscriber::PREFIX, '/'))
        ) {
            return;
        }

        $event->getResponse()->headers->set('Access-Control-Allow-Origin', '*');
    }
}
