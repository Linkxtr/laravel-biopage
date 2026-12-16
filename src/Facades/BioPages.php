<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Facades;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Facade;
use Linkxtr\Biopage\Models\BioBlock;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Biopage\Services\BioPageAnalytics;
use Linkxtr\Biopage\Services\BioPageManager;
use Linkxtr\Biopage\Services\BioPageResolutionEngine;

/**
 * @method static BioPage create(array<string, mixed> $attributes, list<int> $pixelIds = [])
 * @method static BioPage update(BioPage $page, array<string, mixed> $attributes, ?list<int> $pixelIds = null)
 * @method static BioPage publish(BioPage $page)
 * @method static BioPage draft(BioPage $page)
 * @method static BioPage archive(BioPage $page)
 * @method static bool delete(BioPage $page)
 * @method static BioPage|null findByHandle(string $handle, ?string $tenantId = null)
 * @method static BioPage syncPixels(BioPage $page, list<int> $pixelIds)
 * @method static BioBlock addBlock(BioPage $page, array<string, mixed> $attributes)
 * @method static BioBlock updateBlock(BioBlock $block, array<string, mixed> $attributes)
 * @method static bool deleteBlock(BioBlock $block)
 * @method static BioPage reorderBlocks(BioPage $page, list<int> $orderedBlockIds)
 * @method static Collection<int, BioBlock> activeBlocks(BioPage $page)
 * @method static string publicUrl(BioPage $page, bool $qr = false)
 * @method static string qrCodeSvg(BioPage $page)
 * @method static string qrCodeDataUri(BioPage $page)
 * @method static string renderPixels(BioPage $page, ?bool $allowCustomScripts = null)
 * @method static BioPageAnalytics analytics()
 * @method static BioPageResolutionEngine resolution()
 *
 * @see BioPageManager
 */
final class BioPages extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return BioPageManager::class;
    }
}
