<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\SiteContent;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;

final class SiteFooterTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool = new SchemaTool($em);
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $em->persist((new SiteContent())->setAboutText('Texte.')->setCvFileName('cv.pdf')->setCvOriginalName('CV.pdf'));
        $em->flush();

        // The recipe list answers 200 without its API, which is enough to reach the footer.
        static::getContainer()->set('http_client', new MockHttpClient(
            static fn (): never => throw new TransportException('API down'),
        ));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePages(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'taquin' => ['/app/taquin'];
        yield 'motus' => ['/app/motus'];
        yield 'cookbook' => ['/app/cookbook'];
        yield 'contact' => ['/contact'];
        yield 'mentions légales' => ['/mentions-legales'];
        yield "conditions d'utilisation" => ['/conditions-utilisation'];
        yield 'plan du site' => ['/plan-du-site'];
        yield 'connexion' => ['/login'];
    }

    /**
     * @dataProvider providePages
     */
    public function testEveryPageCarriesTheWholeFooterOnce(string $path): void
    {
        $crawler = $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();

        $footer = $crawler->filter('body > footer');
        self::assertCount(1, $footer);

        foreach ([
            'a[href="https://github.com/korhy"]',
            'a[href^="https://www.linkedin.com/in/"]',
            'a[download="CV.pdf"]',
            'a[href="/contact"]',
            'a[href="/mentions-legales"]',
            'a[href="/conditions-utilisation"]',
            'a[href="/plan-du-site"]',
        ] as $link) {
            self::assertCount(1, $footer->filter($link), $link);
        }

        self::assertCount(1, $crawler->filter('a[href="https://github.com/korhy"]'), 'Les liens ne vivent que dans le footer.');
    }
}
