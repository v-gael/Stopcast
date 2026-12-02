<?php

declare(strict_types=1);

namespace App\Controller;

use App\Display\DisplayPageState;
use App\Display\Pairing\QrCodeSvg;
use App\Display\Pairing\ScreenPairing;
use App\Display\ShowcaseScreens;
use App\Enum\DisplayTheme;
use App\Enum\ShowcaseScreenMode;
use App\EventListener\SameOriginFramingListener;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class ShowcaseController extends AbstractController
{
    private const string PAIRING_CODE = 'K7F-3QX';

    public function __construct(
        private readonly ShowcaseScreens $showcaseScreens,
        private readonly QrCodeSvg $qrCodeSvg,
    ) {
    }

    #[Route('/vitrine/ecran', name: 'app_showcase_screen', defaults: [SameOriginFramingListener::ATTRIBUTE => true], methods: ['GET'])]
    public function screen(Request $request, #[MapQueryParameter] ShowcaseScreenMode $mode = ShowcaseScreenMode::Rotation): Response
    {
        $homeUrl = $this->generateUrl('app_home', [], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->render('showcase/screen.html.twig', [
            'mode' => $mode,
            ...DisplayPageState::screens($mode->isWalkthroughDevice() ? $this->showcaseScreens->walkthroughDevice() : $this->showcaseScreens->all())->templateVariables(),
            'now' => $this->showcaseScreens->now(),
            'device' => ['screenDuration' => 4, 'refreshInterval' => 0, 'theme' => DisplayTheme::Dark],
            'code' => self::PAIRING_CODE,
            'remaining_seconds' => ScreenPairing::CODE_DISPLAY_SECONDS,
            'pairing_url' => $homeUrl,
            'qr_code' => $this->qrCodeSvg->render($homeUrl),
            'host' => $request->getHttpHost(),
        ]);
    }
}
