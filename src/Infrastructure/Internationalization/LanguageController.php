<?php

namespace App\Infrastructure\Internationalization;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LanguageController extends AbstractController
{
    #[Route('/change-locale/{locale}', name: 'change_locale', requirements: ['locale' => 'en|es|fr|pl|de|nl'])]
    public function changeLocale(string $locale, Request $request): Response
    {
        $session = $request->getSession();
        $session->start();

        $session->set('_locale', $locale);

        $request->setLocale($locale);

        $referer = $request->headers->get('referer');
        if ($referer) {
            return $this->redirect($referer);
        }

        return $this->redirectToRoute('scanner_index');
    }
}
