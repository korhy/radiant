<?php

declare(strict_types=1);

namespace App\Tests\Smoke;

use App\Entity\App;
use App\Service\Motus\MotusService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Minimal safety net: every public route must render without an exception.
 *
 * These catch Stream Deck contract regressions in particular — an `App` row
 * whose `_icon_<slug>.html.twig` partial is missing breaks the homepage, not
 * the mini-app's own page.
 */
final class PublicRoutesTest extends WebTestCase
{
    private const EXTERNAL_URL = 'https://gestion-bachelor.clementboudinel.fr/';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->resetSchema();
    }

    private function resetSchema(): void
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $metadata = $em->getMetadataFactory()->getAllMetadata();

        $tool = new SchemaTool($em);
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    /**
     * A real Stream Deck tile, so the homepage actually exercises the dynamic
     * `components/_icon_<slug>.html.twig` include.
     */
    private function seedStreamDeckTile(string $slug, string $route): void
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $app = (new App())
            ->setSlug($slug)
            ->setLabel(ucfirst($slug))
            ->setRoute($route)
            ->setPosition(1);

        $em->persist($app);
        $em->flush();
    }

    private function seedExternalTile(): void
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $em->persist((new App())
            ->setSlug('gestion-bachelor')
            ->setLabel('Planning Educ’')
            ->setUrl(self::EXTERNAL_URL)
            ->setPosition(2));
        $em->flush();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function publicRouteProvider(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'taquin' => ['/app/taquin'];
        yield 'motus' => ['/app/motus'];
        yield 'contact' => ['/contact'];
        yield 'mentions légales' => ['/mentions-legales'];
        yield "conditions d'utilisation" => ['/conditions-utilisation'];
        yield 'plan du site' => ['/plan-du-site'];
        yield 'connexion' => ['/login'];
        yield 'robots' => ['/robots.txt'];
        yield 'sitemap' => ['/sitemap.xml'];
    }

    /**
     * @dataProvider publicRouteProvider
     */
    public function testPublicRouteRespondsSuccessfully(string $path): void
    {
        $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();
    }

    public function testHomepageRendersTheStreamDeckTileAndItsIconPartial(): void
    {
        $this->seedStreamDeckTile('taquin', 'taquin');

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame(
            1,
            $crawler->filter('a[href="/app/taquin"] svg')->count(),
            'La tuile doit rendre son partiel d\'icône.'
        );
    }

    /**
     * @dataProvider provideExternalTilePages
     */
    public function testAnExternalAppOpensInANewWindowAndSaysSo(string $path): void
    {
        $this->seedExternalTile();

        $link = $this->client->request('GET', $path)->filter(sprintf('a[href="%s"]', self::EXTERNAL_URL));

        self::assertResponseIsSuccessful();
        self::assertCount(1, $link);
        self::assertSame('_blank', $link->attr('target'));
        self::assertSame('Planning Educ’ (nouvelle fenêtre)', $link->text());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideExternalTilePages(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'plan du site' => ['/plan-du-site'];
    }

    public function testAnAppUnderConstructionSaysSo(): void
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist((new App())
            ->setSlug('pharenos')
            ->setLabel('Pharenos')
            ->setUrl('https://preprod-pharenos.clementboudinel.fr/')
            ->setUnderConstruction(true)
            ->setPosition(1));
        $em->flush();

        $tile = 'a[href="https://preprod-pharenos.clementboudinel.fr/"]';

        self::assertSame('Pharenos En construction (nouvelle fenêtre)', $this->client->request('GET', '/')->filter($tile)->text());
        self::assertSame('Pharenos (nouvelle fenêtre) (en construction)', $this->client->request('GET', '/plan-du-site')->filter($tile)->ancestors()->first()->text());
    }

    /**
     * @dataProvider provideDestinations
     */
    public function testAnAppNeedsExactlyOneDestination(?string $route, ?string $url, bool $valid): void
    {
        $app = (new App())->setSlug('app')->setLabel('App')->setRoute($route)->setUrl($url);

        $violations = static::getContainer()->get(ValidatorInterface::class)->validate($app);

        self::assertSame($valid, 0 === $violations->count());
    }

    /**
     * @return iterable<string, array{?string, ?string, bool}>
     */
    public static function provideDestinations(): iterable
    {
        yield 'route seule' => ['taquin', null, true];
        yield 'URL seule' => [null, self::EXTERNAL_URL, true];
        yield 'aucune' => [null, null, false];
        yield 'les deux' => ['taquin', self::EXTERNAL_URL, false];
        yield 'schéma exécutable' => [null, 'javascript:alert(1)', false];
    }

    public function testTheSitemapListsThePagesAndTheAppsOnTheProductionDomain(): void
    {
        $this->seedStreamDeckTile('taquin', 'taquin');
        $this->seedExternalTile();

        $this->client->request('GET', '/sitemap.xml');

        self::assertResponseHeaderSame('Content-Type', 'text/xml; charset=UTF-8');
        $sitemap = new \SimpleXMLElement((string) $this->client->getResponse()->getContent());
        $locations = [];
        foreach ($sitemap->url as $url) {
            $locations[] = (string) $url->loc;
        }

        self::assertSame([
            'https://clementboudinel.fr/',
            'https://clementboudinel.fr/contact',
            'https://clementboudinel.fr/mentions-legales',
            'https://clementboudinel.fr/conditions-utilisation',
            'https://clementboudinel.fr/plan-du-site',
            'https://clementboudinel.fr/app/taquin',
        ], $locations);
    }

    public function testTheSiteMapPageListsTheApps(): void
    {
        $this->seedStreamDeckTile('taquin', 'taquin');

        $crawler = $this->client->request('GET', '/plan-du-site');

        self::assertSame('Taquin', $crawler->filter('main a[href="/app/taquin"]')->text());
    }

    public function testRobotsPointsToTheSitemap(): void
    {
        $this->client->request('GET', '/robots.txt');

        self::assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
        self::assertStringContainsString(
            'Sitemap: https://clementboudinel.fr/sitemap.xml',
            (string) $this->client->getResponse()->getContent(),
        );
    }

    /**
     * Every page carries its own <title>: the `title` block of base.html.twig
     * exists and child templates fill it in (audit finding F3).
     */
    public function testEachPageHasItsOwnTitle(): void
    {
        $titles = [];

        foreach (['/', '/app/taquin', '/app/motus', '/contact', '/mentions-legales', '/conditions-utilisation', '/plan-du-site'] as $path) {
            $crawler = $this->client->request('GET', $path);
            $titles[$path] = $crawler->filter('title')->text();
        }

        self::assertCount(
            count($titles),
            array_unique($titles),
            'Deux pages partagent le même <title> : le bloc title est probablement contourné.'
        );
    }

    public function testCookbookRendersWithoutTouchingTheNetwork(): void
    {
        static::getContainer()->set('http_client', new MockHttpClient([
            new MockResponse(json_encode(['token' => 'jwt-test'], JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode(['member' => []], JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode(['member' => []], JSON_THROW_ON_ERROR)),
        ], 'https://cookbook.test'));

        $this->client->request('GET', '/app/cookbook');

        self::assertResponseIsSuccessful();
    }

    /**
     * An unavailable external dependency must not break a portfolio page: the
     * list renders degraded, not as a 500 (audit finding S8).
     */
    public function testCookbookDegradesWhenTheApiIsUnreachable(): void
    {
        static::getContainer()->set('http_client', new MockHttpClient(
            static fn () => throw new TransportException('Connection refused'),
            'https://cookbook.test'
        ));

        $crawler = $this->client->request('GET', '/app/cookbook');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(
            'injoignable',
            $crawler->filter('[data-cookbook-target="emptyState"]')->text(),
            'La page doit dire au visiteur que le service externe est en panne.'
        );
    }

    public function testTheCookbookJsonEndpointAnswers503WhenTheApiIsUnreachable(): void
    {
        static::getContainer()->set('http_client', new MockHttpClient(
            static fn () => throw new TransportException('Connection refused'),
            'https://cookbook.test'
        ));

        $this->client->request('GET', '/app/cookbook/recipes');

        self::assertResponseStatusCodeSame(Response::HTTP_SERVICE_UNAVAILABLE);

        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('', $payload['html']);
        self::assertTrue($payload['unavailable']);
    }

    /**
     * JSON endpoints take untyped input: the most exposed spot since
     * declare(strict_types=1) landed.
     */
    public function testMotusGuessRejectsAWrongLength(): void
    {
        $this->client->request(
            'POST',
            '/app/motus/guess',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['guess' => 'A'], JSON_THROW_ON_ERROR)
        );

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testMotusGuessAcceptsAWellFormedGuess(): void
    {
        $length = mb_strlen(static::getContainer()->get(MotusService::class)->getWordOfTheDay());

        $this->client->request(
            'POST',
            '/app/motus/guess',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['guess' => str_repeat('A', $length)], JSON_THROW_ON_ERROR)
        );

        self::assertResponseIsSuccessful();

        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount($length, $payload['result']);
        self::assertIsBool($payload['won']);
    }

    /**
     * The body is free-form JSON: an empty one must yield 400, never 500.
     */
    public function testMotusGuessSurvivesAnEmptyBody(): void
    {
        $this->client->request('POST', '/app/motus/guess', server: ['CONTENT_TYPE' => 'application/json'], content: '');

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    /**
     * Only `^/admin` is covered by `access_control`: this pins down that the
     * back-office cannot be reached anonymously.
     */
    public function testAdminIsNotReachableAnonymously(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(Response::HTTP_FOUND);
        self::assertResponseRedirects('/login');
    }
}
