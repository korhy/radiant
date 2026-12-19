<?php

declare(strict_types=1);

namespace App\Controller;

use App\DTO\ContactDTO;
use App\Form\Type\ContactType;
use App\Service\Contact\ContactRateLimiter;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\NotificationEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Attribute\Route;

final class ContactController extends AbstractController
{
    public function __construct(
        private MailerInterface $mailer,
        private ContactRateLimiter $rateLimiter,
        private LoggerInterface $logger,
        #[Autowire('%admin_email%')] private string $adminEmail,
    ) {
    }

    #[Route('/contact', name: 'contact')]
    public function contact(Request $request): Response
    {
        $data = new ContactDTO();
        $form = $this->createForm(ContactType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Same answer as a real success, so a bot learns nothing. Logged because a browser
            // extension filling the field would lose a genuine message.
            if (null !== $form->get('website')->getData()) {
                $this->logger->warning('Contact message dropped by the honeypot.');

                return $this->confirm();
            }

            if (!$this->rateLimiter->accept($request)) {
                return $this->refuse($form, 'Vous avez déjà envoyé plusieurs messages. Réessayez dans une heure.', Response::HTTP_TOO_MANY_REQUESTS);
            }

            // SPF and DKIM can only sign our own domain: the From header must
            // stay the site address, so the visitor goes to Reply-To instead.
            $email = (new NotificationEmail())
                ->subject('Demande de contact')
                ->htmlTemplate('email/contact.html.twig')
                ->from(new Address($this->adminEmail, 'Formulaire de contact'))
                ->replyTo(new Address($data->email, $data->name))
                ->to($this->adminEmail)
                ->context(['contact' => $data]);

            try {
                $this->mailer->send($email);
            } catch (TransportExceptionInterface $exception) {
                $this->logger->error('Contact message could not be sent.', ['exception' => $exception]);

                return $this->refuse($form, "Votre message n'a pas pu être envoyé. Réessayez dans quelques minutes.", Response::HTTP_SERVICE_UNAVAILABLE);
            }

            return $this->confirm();
        }

        return $this->render('contact/index.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * Renders the form again with what the visitor typed.
     */
    private function refuse(FormInterface $form, string $message, int $status): Response
    {
        $form->addError(new FormError($message));

        return $this->render('contact/index.html.twig', [
            'form' => $form,
        ], new Response(status: $status));
    }

    private function confirm(): Response
    {
        $this->addFlash('success', 'Votre demande de contact a bien été envoyée');

        return $this->redirectToRoute('contact');
    }
}
