<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Experience;
use App\Entity\PersonalProject;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Descriptions are HTML typed in the admin: their formatting reaches the visitor, never a script.
 */
final class HomepageDescriptionTest extends WebTestCase
{
    private const UNSAFE = '<p class="mt-2" onclick="alert(1)">Intro</p><script>alert(2)</script>'
        .'<img src="x" onerror="alert(3)"><a href="javascript:alert(4)">piège</a>';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;

        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool = new SchemaTool($em);
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    /**
     * @dataProvider provideSections
     */
    public function testUnsafeMarkupIsRemoved(string $section): void
    {
        $html = $this->renderDescription($section, self::UNSAFE);

        self::assertStringContainsString('<p>Intro</p>', $html);
        self::assertStringNotContainsString('alert', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    /**
     * @dataProvider provideSections
     */
    public function testParagraphsListsAndLinksAreKept(string $section): void
    {
        $description = '<p>L’essentiel &amp; plus</p><ul><li><strong>PHP</strong></li></ul><p><a href="https://example.test/a">lien</a></p>';

        self::assertSame($description, $this->renderDescription($section, $description));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideSections(): iterable
    {
        yield 'experience' => ['#experience'];
        yield 'project' => ['#projects'];
    }

    private function renderDescription(string $section, string $description): string
    {
        $this->em->persist((new Experience())
            ->setCompany('Acme')
            ->setPosition('Développeur')
            ->setStartDate(new \DateTime('2018-02-21'))
            ->setDescription($description));
        $this->em->persist((new PersonalProject())->setName('Projet')->setDescription($description));
        $this->em->flush();

        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        return trim($crawler->filter($section.' h3')->nextAll()->first()->html());
    }
}
