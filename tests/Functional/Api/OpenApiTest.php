<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use Symfony\Component\Routing\RouterInterface;

/**
 * config/openapi.json is maintained by hand: these tests keep it in step with the routes.
 */
final class OpenApiTest extends ApiTestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function spec(): array
    {
        /** @var array<string, mixed> */
        return json_decode(
            (string) file_get_contents(__DIR__ . '/../../../config/openapi.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function paths(): array
    {
        $paths = self::spec()['paths'] ?? null;
        static::assertIsArray($paths);

        /** @var array<string, array<string, mixed>> */
        return $paths;
    }

    public function testEveryPublicRouteIsDocumented(): void
    {
        static::bootKernel();
        $router = static::getContainer()->get('router');
        static::assertInstanceOf(RouterInterface::class, $router);
        $routes = [];
        foreach ($router->getRouteCollection() as $route) {
            $path = $route->getPath();
            if (str_starts_with($path, '/api/') && !str_starts_with($path, '/api/internal')) {
                $routes[] = $path;
            }
        }
        $documented = array_keys(self::paths());
        sort($documented);
        sort($routes);

        static::assertSame($routes, $documented);
    }

    public function testEveryPathHasSummaryAnswerAndExample(): void
    {
        foreach (self::paths() as $path => $item) {
            static::assertSame(['get'], array_keys($item), $path);
            $get = $item['get'];
            static::assertIsArray($get);
            static::assertIsString($get['summary'] ?? null, $path);
            static::assertNotSame('', $get['summary'], $path);
            static::assertIsArray($get['responses'] ?? null, $path);
            static::assertIsArray($get['responses']['200'] ?? null, $path);
            $content = $get['responses']['200']['content'] ?? null;
            static::assertIsArray($content, $path);
            static::assertNotSame([], $content, $path);
            foreach ($content as $type => $media) {
                static::assertIsArray($media);
                static::assertArrayHasKey('schema', $media, $path . ' ' . $type);
                static::assertArrayHasKey('example', $media, $path . ' ' . $type);
            }
            // Placeholders of the path are declared as parameters
            preg_match_all('/\{(\w+)\}/', $path, $matches);
            $declared = [];
            foreach (is_array($get['parameters'] ?? null) ? $get['parameters'] : [] as $parameter) {
                if (is_array($parameter) && is_string($parameter['name'] ?? null)) {
                    $declared[$parameter['name']] = $parameter['in'] ?? null;
                }
            }
            foreach ($matches[1] as $name) {
                static::assertSame('path', $declared[$name] ?? null, $path . ' ' . $name);
            }
        }
    }

    public function testTheSpecIsServed(): void
    {
        $this->client = static::createClient();
        $spec = $this->get('/api/openapi.json');

        static::assertResponseHeaderSame('Cache-Control', 'max-age=3600, public');
        static::assertResponseHeaderSame('Content-Type', 'application/json');
        static::assertIsString($spec['openapi']);
        static::assertStringStartsWith('3.1', $spec['openapi']);
        static::assertIsArray($spec['info']);
        static::assertSame('Singoldstrom API', $spec['info']['title']);
        static::assertSame([['url' => 'https://singoldstrom.de']], $spec['servers']);
        static::assertSame(self::spec(), $spec);
    }

    public function testInternalEndpointsAreNotPartOfIt(): void
    {
        static::assertStringNotContainsString(
            '/api/internal',
            (string) file_get_contents(__DIR__ . '/../../../config/openapi.json'),
        );
    }
}
