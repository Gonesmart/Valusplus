<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Server-side SVG QR generation (bacon/bacon-qr-code — no imagick). Encodes
 * the plain address only, never a BIP-21/amount URI: the four USDT variants
 * (TRC-20/ERC-20/Polygon/TON) make a malformed or ambiguous payment URI a
 * real risk, and a bare address is unambiguous across all of them.
 */
class QrCode
{
    public static function svg(string $data, int $size = 220): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($size),
            new SvgImageBackEnd(),
        );

        $svg = (new Writer($renderer))->writeString($data);

        // Strip the XML prologue so the <svg> element embeds directly
        // inline in HTML rather than as a standalone document.
        return preg_replace('/^<\?xml.*?\?>\s*/', '', $svg);
    }
}
