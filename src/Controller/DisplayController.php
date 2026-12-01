<?php

declare(strict_types=1);

namespace App\Controller;

use App\Display\DisplayPage;
use App\Display\Pairing\DisplayCookies;
use App\Display\Pairing\PairedScreen;
use App\Display\Pairing\PairingCode;
use App\Display\Pairing\PairingThrottled;
use App\Display\Pairing\PendingPairing;
use App\Display\Pairing\QrCodeSvg;
use App\Display\Pairing\ScreenPairing;
use App\EventListener\FramedPageToolbarListener;
use App\Security\DeviceUser;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class DisplayController extends AbstractController
{
    use DisplayPageRendering;

    public function __construct(
        private readonly ScreenPairing $screenPairing,
        private readonly DisplayCookies $displayCookies,
        private readonly QrCodeSvg $qrCodeSvg,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/display', name: 'app_display', defaults: [FramedPageToolbarListener::WITHOUT_TOOLBAR => true], methods: ['GET'])]
    public function show(
        Request $request,
        DisplayPage $displayPage,
        #[CurrentUser] ?UserInterface $user,
        #[MapQueryParameter] bool $fragment = false,
    ): Response {
        $screen = $user instanceof DeviceUser ? $user : null;

        if (!$screen instanceof DeviceUser) {
            return $fragment ? new Response(null, Response::HTTP_UNAUTHORIZED) : $this->pairingPage($request);
        }

        return $this->renderDisplayPage(
            $screen->device,
            $displayPage->forDevice($screen->device),
            $fragment,
            $this->generateUrl('app_display', ['fragment' => 1]),
        );
    }

    #[Route('/display/pairing', name: 'app_display_pairing', defaults: [FramedPageToolbarListener::WITHOUT_TOOLBAR => true], methods: ['GET'])]
    public function pairing(Request $request, #[CurrentUser] ?UserInterface $user): Response
    {
        if ($user instanceof DeviceUser) {
            return new Response(null, Response::HTTP_RESET_CONTENT);
        }

        return $this->pairingResponse($request, 'display/_pairing.html.twig', new Response(null, Response::HTTP_RESET_CONTENT));
    }

    private function pairingPage(Request $request): Response
    {
        return $this->pairingResponse($request, 'display/pairing.html.twig', $this->redirectToRoute('app_display', status: Response::HTTP_SEE_OTHER));
    }

    private function pairingResponse(Request $request, string $template, Response $whenPaired): Response
    {
        $state = $this->screenPairing->forScreen($this->displayCookies->pairingSecret($request), $request->getClientIp() ?? '');

        if ($state instanceof PairedScreen) {
            $this->displayCookies->setScreen($whenPaired, $state->screenSecret, $this->clock->now());
            $this->displayCookies->clearPairing($whenPaired);

            return $whenPaired;
        }

        return $this->renderPairing($template, $request, $state);
    }

    private function renderPairing(string $template, Request $request, PendingPairing|PairingThrottled $state): Response
    {
        $pending = $state instanceof PendingPairing ? $state : null;
        $pairingUrl = $pending instanceof PendingPairing
            ? $this->generateUrl('app_device_pair_scanned', ['code' => $pending->code], UrlGeneratorInterface::ABSOLUTE_URL)
            : null;

        $response = $this->render($template, [
            'code' => $pending instanceof PendingPairing ? PairingCode::format($pending->code) : null,
            'remaining_seconds' => $pending instanceof PendingPairing ? $pending->remainingSeconds($this->clock->now()) : null,
            'pairing_url' => $pairingUrl,
            'qr_code' => null === $pairingUrl ? null : $this->qrCodeSvg->render($pairingUrl),
            'host' => $request->getHttpHost(),
        ], new Response(status: $pending instanceof PendingPairing ? Response::HTTP_OK : Response::HTTP_TOO_MANY_REQUESTS));

        if ($pending instanceof PendingPairing) {
            $this->displayCookies->setPairing($response, $pending->requestSecret);
        }

        return $response;
    }
}
