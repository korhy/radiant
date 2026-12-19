<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\Admin\ExperienceCrudController;
use App\Entity\Admin;
use App\Entity\Experience;
use App\Entity\PersonalProject;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tags, link and image are optional in the admin: the homepage has to render without them, and a
 * typo in the tags must not erase the ones already stored.
 */
final class IncompleteHomepageContentTest extends WebTestCase
{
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

    public function testAnExperienceWithoutTagsRendersWithoutAnEmptyList(): void
    {
        $this->seedExperience(null);

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#experience h3', 'Développeur');
        self::assertCount(0, $crawler->filter('#experience ul'));
    }

    public function testAProjectWithoutLinkImageOrTagsRendersItsNameAlone(): void
    {
        $this->em->persist((new PersonalProject())->setName('Projet discret'));
        $this->em->flush();

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#projects h3', 'Projet discret');
        self::assertCount(0, $crawler->filter('#projects a, #projects img, #projects ul'));
    }

    /**
     * @dataProvider provideInvalidTags
     */
    public function testInvalidTagsAreRefusedAndTheStoredOnesKept(string $json): void
    {
        $experience = $this->seedExperience(['tags' => ['PHP']]);

        $this->submitTags($experience, $json);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('{"tags": ["PHP", "Symfony"]}', $this->client->getCrawler()->filter('.invalid-feedback')->text());
        self::assertSame(['tags' => ['PHP']], $this->storedTags($experience));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidTags(): iterable
    {
        yield 'broken JSON' => ['{"tags": ["PHP",]}'];
        yield 'a scalar' => ['"PHP"'];
        yield 'a bare list' => ['["PHP"]'];
        yield 'tags that are not texts' => ['{"tags": [["PHP"]]}'];
    }

    public function testValidTagsAreSaved(): void
    {
        $experience = $this->seedExperience(null);

        $this->submitTags($experience, '{"tags": ["PHP", "Twig"]}');

        self::assertResponseRedirects();
        self::assertSame(['tags' => ['PHP', 'Twig']], $this->storedTags($experience));
    }

    public function testTagsCanBeEmptied(): void
    {
        $experience = $this->seedExperience(['tags' => ['PHP']]);

        $this->submitTags($experience, '');

        self::assertResponseRedirects();
        self::assertNull($this->storedTags($experience));
    }

    /**
     * @param array<string, mixed>|null $tags
     */
    private function seedExperience(?array $tags): Experience
    {
        $experience = (new Experience())
            ->setCompany('Acme')
            ->setPosition('Développeur')
            ->setStartDate(new \DateTime('2018-02-21'))
            ->setTags($tags);
        $this->em->persist($experience);
        $this->em->flush();

        return $experience;
    }

    private function submitTags(Experience $experience, string $json): void
    {
        $admin = (new Admin())->setUsername('admin')->setEmail('admin@example.org')->setPassword('unused')->setRoles(['ROLE_ADMIN']);
        $this->em->persist($admin);
        $this->em->flush();
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', '/admin?'.http_build_query([
            'crudAction' => 'edit',
            'crudControllerFqcn' => ExperienceCrudController::class,
            'entityId' => $experience->getId(),
        ]));
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->filter('form#edit-Experience-form')->form([
            'Experience[jsonTags]' => $json,
        ]));
    }

    private function storedTags(Experience $experience): mixed
    {
        $json = $this->em->getConnection()->fetchOne('SELECT tags FROM experience WHERE id = ?', [$experience->getId()]);

        return null === $json ? null : json_decode($json, true);
    }
}
