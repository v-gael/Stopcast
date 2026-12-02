<?php

declare(strict_types=1);

namespace App\Display\Pairing;

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;

final readonly class QrCodeSvg
{
    private const int SIZE = 300;

    private const int MARGIN = 36;

    public function render(string $data): string
    {
        return new SvgWriter()->write(new QrCode($data, size: self::SIZE, margin: self::MARGIN), options: [
            SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true,
            SvgWriter::WRITER_OPTION_EXCLUDE_SVG_WIDTH_AND_HEIGHT => true,
        ])->getString();
    }
}
