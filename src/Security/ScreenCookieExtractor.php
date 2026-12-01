<?php

declare(strict_types=1);

namespace App\Security;

use App\Display\Pairing\DisplayCookies;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\AccessToken\AccessTokenExtractorInterface;

final readonly class ScreenCookieExtractor implements AccessTokenExtractorInterface
{
    public function __construct(
        private DisplayCookies $displayCookies,
    ) {
    }

    public function extractAccessToken(Request $request): ?string
    {
        return $this->displayCookies->screenSecret($request);
    }
}
