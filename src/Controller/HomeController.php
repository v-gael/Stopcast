<?php

declare(strict_types=1);

namespace App\Controller;

use App\Display\Pairing\QrCodeSvg;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

final class HomeController extends AbstractController
{
    use TargetPathTrait;

    private const string OPENED_FOR_TARGET_PATH = 'login_panel_opened_for';

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(Request $request, AuthenticationUtils $authenticationUtils, QrCodeSvg $qrCodeSvg): Response
    {
        $hasSession = $request->hasPreviousSession();

        $error = $hasSession ? $authenticationUtils->getLastAuthenticationError() : null;

        return $this->render('home/index.html.twig', [
            'login_username' => $hasSession ? $authenticationUtils->getLastUsername() : '',
            'login_error' => $error,
            'qr_code' => $qrCodeSvg->render($this->generateUrl('app_home', [], UrlGeneratorInterface::ABSOLUTE_URL)),
            'login_panel_open' => $error instanceof \Symfony\Component\Security\Core\Exception\AuthenticationException || ($hasSession && $this->isFirstVisitAfterARedirectToLogin($request->getSession())),
        ]);
    }

    private function isFirstVisitAfterARedirectToLogin(SessionInterface $session): bool
    {
        $targetPath = $this->getTargetPath($session, 'main');

        if (null === $targetPath || $session->get(self::OPENED_FOR_TARGET_PATH) === $targetPath) {
            return false;
        }

        $session->set(self::OPENED_FOR_TARGET_PATH, $targetPath);

        return true;
    }
}
