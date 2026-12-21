<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\InitialData;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;

/**
 * Renders the Twig shell for the React app. Routing inside the page is done by React.
 * Also lists the pages for search engines (/sitemap.xml).
 */
final class FrontendController extends AbstractController
{
    private const array PAGES = [
        'home' => [
            'title' => 'Singoldstrom – Sonnenstrom in Schwabmünchen',
            'description' => 'Wie viel Sonnenstrom erzeugt Schwabmünchen gerade? Geschätzte PV-Leistung, Ausbau von Photovoltaik und Speichern sowie alle öffentlichen Ladesäulen.',
        ],
        'charging' => [
            'title' => 'Ladesäulen – Singoldstrom',
            'description' => 'Alle öffentlichen Ladesäulen im Umkreis von 5 km um Schwabmünchen: Karte, Liste, Ladeleistung und Steckertypen laut Ladesäulenregister der Bundesnetzagentur.',
        ],
        'about' => [
            'title' => 'Über das Projekt – Singoldstrom',
            'description' => 'Wer hinter Singoldstrom steckt und warum es das Projekt gibt; dazu Quellcode und offene Daten.',
        ],
        'methodology' => [
            'title' => 'Methodik – Singoldstrom',
            'description' => 'Wie Singoldstrom die PV-Erzeugung in Schwabmünchen schätzt: Datenquellen, Annahmen und Grenzen.',
        ],
        'imprint' => [
            'title' => 'Impressum – Singoldstrom',
            'description' => 'Impressum von Singoldstrom.',
        ],
        'scenario' => [
            'title' => 'Gedankenspiel: mehr Sonne, mehr Speicher – Singoldstrom',
            'description' => 'Wie viel ihres Strombedarfs könnte Schwabmünchen mit mehr Solaranlagen und Speichern decken?',
        ],
        'my-unit' => [
            'title' => 'Meine Anlage fehlt? – Singoldstrom',
            'description' => 'So tragen Sie eine PV-Anlage oder ein Balkonkraftwerk ins Marktstammdatenregister ein.',
        ],
        'records' => [
            'title' => 'Rekorde – Singoldstrom',
            'description' => 'Sonnenstrom-Rekorde in Schwabmünchen: ertragsreichster Tag, höchste Leistung, längste grüne Phase.',
        ],
        'plants' => [
            'title' => 'Anlagenkarte – Singoldstrom',
            'description' => 'Große Solaranlagen, Wasserkraft, Biogas, Blockheizkraftwerke, Batteriespeicher und Ladesäulen in Schwabmünchen auf einer Karte.',
        ],
        'review' => [
            'title' => 'Jahresrückblick – Singoldstrom',
            'description' => 'Ein Jahr Sonnenstrom in Schwabmünchen: Erzeugung je Monat, Zubau, CO₂ und E-Auto-Anteil.',
        ],
        'review-month' => [
            'title' => 'Monatsbericht – Singoldstrom',
            'description' => 'Ein Monat Sonnenstrom in Schwabmünchen: Erzeugung, sonnigster Tag, Zubau, Marktwert und CO₂.',
        ],
        'status' => [
            'title' => 'Status – Singoldstrom',
            'description' => 'Aktualität der Datenquellen von Singoldstrom.',
        ],
        'data' => [
            'title' => 'Daten – Singoldstrom',
            'description' => 'Zusammengefasste Daten von Singoldstrom als CSV, mit Quellen und Lizenzen.',
        ],
        'grid' => [
            'title' => 'Stromnetz – Singoldstrom',
            'description' => 'Netzfrequenz, Strommix in Deutschland und Börsenstrompreise der letzten 30 Tage.',
        ],
        'developer' => [
            'title' => 'API und Home Assistant – Singoldstrom',
            'description' => 'Offene API von Singoldstrom mit OpenAPI-Beschreibung und einer Vorlage für Home Assistant.',
        ],
        'embed' => [
            'title' => 'Einbetten und Kiosk – Singoldstrom',
            'description' => 'Das Singoldstrom-Widget in die eigene Website einbetten oder den Kiosk-Modus für einen Bildschirm nutzen.',
        ],
        'widget' => [
            'title' => 'Sonnenstrom in Schwabmünchen – Singoldstrom',
            'description' => 'Widget: Wie viel Sonnenstrom erzeugt Schwabmünchen gerade?',
        ],
        'kiosk' => [
            'title' => 'Kiosk – Singoldstrom',
            'description' => 'Vollbildansicht von Singoldstrom für einen Bildschirm.',
        ],
        'privacy' => [
            'title' => 'Datenschutz – Singoldstrom',
            'description' => 'Datenschutzerklärung von Singoldstrom: keine Cookies, kein Tracking.',
        ],
    ];

    /** Views without header, footer, manifest and service worker; not indexed, theme from the address only */
    private const array BARE = ['widget', 'kiosk'];

    /** The embedded data sits inside a script element: no "<" may survive, or "</script>" would end it */
    private const int EMBED_FLAGS =
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

    public function __construct(
        private readonly InitialData $initialData,
    ) {}

    #[Route('/', name: 'home', methods: ['GET'])]
    #[Route('/ladesaeulen', name: 'charging', methods: ['GET'])]
    #[Route('/karte', name: 'plants', methods: ['GET'])]
    #[Route('/ueber', name: 'about', methods: ['GET'])]
    #[Route('/methodik', name: 'methodology', methods: ['GET'])]
    #[Route('/impressum', name: 'imprint', methods: ['GET'])]
    #[Route('/datenschutz', name: 'privacy', methods: ['GET'])]
    #[Route('/meine-anlage', name: 'my-unit', methods: ['GET'])]
    #[Route('/szenario', name: 'scenario', methods: ['GET'])]
    #[Route('/daten', name: 'data', methods: ['GET'])]
    #[Route('/status', name: 'status', methods: ['GET'])]
    #[Route('/rekorde', name: 'records', methods: ['GET'])]
    #[Route('/netz', name: 'grid', methods: ['GET'])]
    #[Route('/entwickler', name: 'developer', methods: ['GET'])]
    #[Route('/einbetten', name: 'embed', methods: ['GET'])]
    #[Route('/widget', name: 'widget', methods: ['GET'])]
    #[Route('/kiosk', name: 'kiosk', methods: ['GET'])]
    #[Route('/rueckblick', name: 'review', methods: ['GET'])]
    #[Route('/rueckblick/{year}', name: 'review-year', requirements: ['year' => '\d{4}'], methods: ['GET'])]
    #[Route(
        '/rueckblick/{year}/{month}',
        name: 'review-month',
        requirements: ['year' => '\d{4}', 'month' => '0[1-9]|1[0-2]'],
        methods: ['GET'],
    )]
    public function page(Request $request): Response
    {
        $name = (string) $request->attributes->get('_route');
        // Year and month share the preview image of the review; the month has its own title
        $key = in_array($name, ['review-year', 'review-month'], true) ? 'review' : $name;
        $page = self::PAGES[$name] ?? self::PAGES[$key] ?? self::PAGES['home'];
        $bare = in_array($name, self::BARE, true);

        // Start page only: the answers behind its first picture, so the live tile is complete without waiting for the API
        $initial = 'home' === $name ? $this->initialData->home() : null;

        $response = $this->render('app.html.twig', [
            'initial_data' => null === $initial ? null : json_encode($initial, self::EMBED_FLAGS),
            'title' => $page['title'],
            'description' => $page['description'],
            'canonical' => $request->getSchemeAndHttpHost() . $request->getPathInfo(),
            'bare' => $bare,
            // Preview image for links: one per page in public/og (rendered from frontend/og/pages.json), the general
            // one for the start page and the bare views
            'og_image' =>
                $request->getSchemeAndHttpHost()
                    . ($bare || 'home' === $key ? '/og-image.png' : '/og/' . $key . '.png'),
        ]);
        $response->setPublic();
        $response->setMaxAge(300);

        return $response;
    }

    /**
     * Every page of the shell that may be indexed: no bare views, no routes with placeholders.
     */
    #[Route('/sitemap.xml', name: 'sitemap', methods: ['GET'])]
    public function sitemap(Request $request, RouterInterface $router): Response
    {
        $paths = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            $isPage = $route->getDefault('_controller') === self::class . '::page';
            if (!$isPage || in_array($name, self::BARE, true) || str_contains($route->getPath(), '{')) {
                continue;
            }
            $paths[] = $route->getPath();
        }

        $response = $this->render('sitemap.xml.twig', [
            'base' => $request->getSchemeAndHttpHost(),
            'paths' => $paths,
        ]);
        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');
        $response->setPublic();
        $response->setMaxAge(86_400);

        return $response;
    }
}
