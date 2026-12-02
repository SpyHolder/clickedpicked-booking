<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class QrCodeService
{
    /**
     * Render QR Code berformat SVG vektor siap tampil di halaman web maupun cetak.
     */
    public function renderSvg(string $payload): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'eccLevel' => EccLevel::M,
            'quietzoneSize' => 2,
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
            'drawLightModules' => false,
            'svgUseFillAttributes' => false,
            'svgDefs' => '<style>.qr-svg{background:#ffffff;display:block;}.qr-svg .dark{fill:#172033;}</style>',
        ]);

        return (new QRCode($options))->render($payload);
    }

    /**
     * Render QR Code berformat PNG resolusi tinggi siap cetak/unduh.
     */
    public function renderPng(string $payload, int $scale = 12): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'eccLevel' => EccLevel::M,
            'quietzoneSize' => 4,
            'scale' => max(4, $scale),
            'outputBase64' => false,
            'imageTransparent' => false,
            'bgColor' => [255, 255, 255],
        ]);

        return (new QRCode($options))->render($payload);
    }
}
