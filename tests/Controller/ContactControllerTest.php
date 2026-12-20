<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;

final class ContactControllerTest extends WebTestCase
{
    /**
     * SPF and DKIM only sign our own domain, so the visitor address must never
     * reach the From header (audit finding S4).
     */
    public function testTheVisitorAddressLandsInReplyToNotInFrom(): void
    {
        $client = $this->createClientWithFreshLimiter();
        $adminEmail = static::getContainer()->getParameter('admin_email');

        $crawler = $client->request('GET', '/contact');

        $client->submit($crawler->selectButton('Envoyer')->form([
            'contact[name]' => 'Visiteuse Curieuse',
            'contact[email]' => 'visiteuse@example.org',
            'contact[message]' => 'Bonjour, un message assez long pour passer la validation.',
        ]));

        self::assertResponseRedirects('/contact');
        self::assertEmailCount(1);

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        self::assertSame($adminEmail, $email->getFrom()[0]->getAddress());
        self::assertSame('visiteuse@example.org', $email->getReplyTo()[0]->getAddress());
        self::assertSame($adminEmail, $email->getTo()[0]->getAddress());
    }

    public function testAnInvalidSubmissionSendsNothing(): void
    {
        $client = $this->createClientWithSchema();

        $crawler = $client->request('GET', '/contact');

        $client->submit($crawler->selectButton('Envoyer')->form([
            'contact[name]' => 'X',
            'contact[email]' => 'pas-une-adresse',
            'contact[message]' => 'court',
        ]));

        // 422: the form is re-rendered with its errors, nothing is sent.
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertEmailCount(0);
        self::assertSelectorTextContains('#contact_name_error1', 'Cette chaîne est trop courte');
        self::assertSelectorTextContains('#contact_email_error1', "Cette valeur n'est pas une adresse e-mail valide");
    }

    public function testAFilledHoneypotSendsNothingButLooksLikeASuccess(): void
    {
        $client = $this->createClientWithFreshLimiter();

        $this->submitMessage($client, [], 'https://spam.example');

        self::assertResponseRedirects('/contact');
        self::assertEmailCount(0);
    }

    public function testAMailOutageIsReportedWithoutLosingTheText(): void
    {
        $dsn = $_ENV['MAILER_DSN'];
        // Nothing listens on this port: the connection is refused at once.
        $_ENV['MAILER_DSN'] = $_SERVER['MAILER_DSN'] = 'smtp://127.0.0.1:1';

        try {
            $client = $this->createClientWithFreshLimiter();
            $this->submitMessage($client);
        } finally {
            $_ENV['MAILER_DSN'] = $_SERVER['MAILER_DSN'] = $dsn;
        }

        self::assertResponseStatusCodeSame(Response::HTTP_SERVICE_UNAVAILABLE);
        self::assertSelectorTextContains('[role="alert"]', "n'a pas pu être envoyé");
        self::assertSelectorTextContains('textarea', 'un message assez long');
    }

    public function testTheSixthMessageInAnHourIsRefusedWithoutLosingTheText(): void
    {
        $client = $this->createClientWithFreshLimiter();

        $this->sendFiveMessages($client, ['HTTP_X_FORWARDED_FOR' => '203.0.113.7']);
        $this->submitMessage($client, ['HTTP_X_FORWARDED_FOR' => '203.0.113.7']);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertEmailCount(0);
        self::assertSelectorTextContains('[role="alert"]', 'Réessayez dans une heure');
        self::assertSelectorTextContains('textarea', 'un message assez long');

        $this->submitMessage($client, ['HTTP_X_FORWARDED_FOR' => '203.0.113.8']);
        self::assertResponseRedirects('/contact');
    }

    /**
     * In production every visitor arrives from a Cloudflare address: counting that one would
     * lock the form for everybody.
     */
    public function testVisitorsBehindCloudflareAreCountedSeparately(): void
    {
        $client = $this->createClientWithFreshLimiter();
        $edge = ['HTTP_X_FORWARDED_FOR' => '104.16.0.1'];

        $this->sendFiveMessages($client, $edge + ['HTTP_CF_CONNECTING_IP' => '203.0.113.7']);

        $this->submitMessage($client, $edge + ['HTTP_CF_CONNECTING_IP' => '203.0.113.8']);
        self::assertResponseRedirects('/contact');

        $this->submitMessage($client, $edge + ['HTTP_CF_CONNECTING_IP' => '203.0.113.7']);
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
    }

    public function testAForgedCloudflareHeaderDoesNotResetTheLimit(): void
    {
        $client = $this->createClientWithFreshLimiter();
        $direct = ['HTTP_X_FORWARDED_FOR' => '203.0.113.7'];

        $this->sendFiveMessages($client, $direct);
        $this->submitMessage($client, $direct + ['HTTP_CF_CONNECTING_IP' => '198.51.100.1']);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
    }

    public function testAnIpv6VisitorCannotResetTheLimitByChangingAddressInTheirNetwork(): void
    {
        $client = $this->createClientWithFreshLimiter();

        $this->sendFiveMessages($client, ['HTTP_X_FORWARDED_FOR' => '2001:db8::1']);

        $this->submitMessage($client, ['HTTP_X_FORWARDED_FOR' => '2001:db8::2']);
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);

        $this->submitMessage($client, ['HTTP_X_FORWARDED_FOR' => '2001:db8:0:1::1']);
        self::assertResponseRedirects('/contact');
    }

    /**
     * The footer reads the site content on every page, the form's included.
     */
    private function createClientWithSchema(): KernelBrowser
    {
        $client = static::createClient();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool = new SchemaTool($em);
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        return $client;
    }

    /**
     * The counters live in a file cache that outlives the test run.
     */
    private function createClientWithFreshLimiter(): KernelBrowser
    {
        $client = $this->createClientWithSchema();
        $pool = static::getContainer()->get('cache.rate_limiter');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();

        return $client;
    }

    /**
     * @param array<string, string> $server
     */
    private function sendFiveMessages(KernelBrowser $client, array $server): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->submitMessage($client, $server);
            self::assertResponseRedirects('/contact');
        }
    }

    /**
     * @param array<string, string> $server
     */
    private function submitMessage(KernelBrowser $client, array $server = [], string $website = ''): void
    {
        $crawler = $client->request('GET', '/contact');

        $client->submit($crawler->selectButton('Envoyer')->form([
            'contact[name]' => 'Visiteuse Curieuse',
            'contact[email]' => 'visiteuse@example.org',
            'contact[message]' => 'Bonjour, un message assez long pour passer la validation.',
            'contact[website]' => $website,
        ]), [], $server);
    }
}
