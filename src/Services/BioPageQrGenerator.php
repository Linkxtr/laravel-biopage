<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Services;

use Linkxtr\QrCode\Facades\QrCode;
use Linkxtr\QrCode\Generator;
use Linkxtr\QrCode\Support\QrCodeResult;
use Linkxtr\QrCode\ValueObjects\Colors\Rgb;

/**
 * Generates branded scannable QR codes for bio pages using linkxtr/laravel-qrcode.
 */
final class BioPageQrGenerator
{
    /**
     * Generate an inline-ready SVG QR code for the given URL.
     *
     * @param  array<string, mixed>|null  $qrOptions
     */
    public function svg(string $url, ?array $qrOptions = null, ?int $overrideSize = null): string
    {
        return $this->generate($url, $qrOptions, $overrideSize)->toHtml();
    }

    /**
     * Generate a Base64 SVG data URI QR code for the given URL.
     *
     * @param  array<string, mixed>|null  $qrOptions
     */
    public function dataUri(string $url, ?array $qrOptions = null, ?int $overrideSize = null): string
    {
        return $this->generate($url, $qrOptions, $overrideSize)->toDataUri();
    }

    /**
     * @param  array<string, mixed>|null  $qrOptions
     */
    private function generate(string $url, ?array $qrOptions, ?int $overrideSize): QrCodeResult
    {
        $defaults = config('laravel-biopage.qr', []);
        $options = array_merge(is_array($defaults) ? $defaults : [], $qrOptions ?? []);

        $builder = QrCode::format('svg');

        $size = $overrideSize ?? (is_int($options['size'] ?? null) ? $options['size'] : 280);
        if ($size > 0) {
            $builder = $builder->size($size);
        }

        if (is_int($options['margin'] ?? null) && $options['margin'] >= 0) {
            $builder = $builder->margin($options['margin']);
        }

        $builder = $this->applyStylingOptions($builder, $options);
        $builder = $this->applyColors($builder, $options);

        return $builder->generate($url);
    }

    /**
     * @param  array<array-key, mixed>  $options
     */
    private function applyStylingOptions(Generator $builder, array $options): Generator
    {
        if (is_string($options['error_correction'] ?? null) && $options['error_correction'] !== '') {
            $builder = $builder->errorCorrection($options['error_correction']);
        }

        if (is_string($options['style'] ?? null) && $options['style'] !== '') {
            $builder = $builder->style($options['style']);
        }

        if (is_string($options['eye_style'] ?? null) && $options['eye_style'] !== '') {
            $builder = $builder->eye($options['eye_style']);
        }

        return $builder;
    }

    /**
     * @param  array<array-key, mixed>  $options
     */
    private function applyColors(Generator $builder, array $options): Generator
    {
        $foreground = $options['color'] ?? null;
        if ((is_string($foreground) && trim($foreground) !== '') || is_array($foreground)) {
            $rgb = Rgb::parse($foreground);
            $builder = $builder->color($rgb->red, $rgb->green, $rgb->blue, $rgb->alpha);
        }

        $background = $options['background_color'] ?? null;
        if ((is_string($background) && trim($background) !== '') || is_array($background)) {
            $bgRgb = Rgb::parse($background);
            $builder = $builder->backgroundColor($bgRgb->red, $bgRgb->green, $bgRgb->blue, $bgRgb->alpha);
        }

        return $builder;
    }
}
