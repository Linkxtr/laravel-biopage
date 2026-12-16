<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Linkxtr\Biopage\DTOs\CachedBioPage;
use Linkxtr\Biopage\Exceptions\BioPageArchivedException;
use Linkxtr\Biopage\Exceptions\BioPageNotFoundException;
use Linkxtr\Biopage\Jobs\ProcessBioPageViewJob;
use Linkxtr\Biopage\Services\BioPageResolutionEngine;
use Linkxtr\Biopage\Services\BioPageViewModelBuilder;

/**
 * Serves public Link-in-Bio pages and dispatches view tracking.
 */
final class BioPageController extends Controller
{
    public function __construct(
        private readonly BioPageResolutionEngine $engine,
        private readonly BioPageViewModelBuilder $viewModelBuilder,
    ) {}

    /**
     * Render a published bio page for the requested handle.
     */
    public function show(string $handle, Request $request): Response
    {
        try {
            $cachedPage = $this->engine->resolvePublishedByHandle($handle);
        } catch (BioPageNotFoundException $exception) {
            abort(404, $exception->getMessage());
        } catch (BioPageArchivedException $exception) {
            abort(410, $exception->getMessage());
        }

        $this->dispatchViewTrackingJob($cachedPage, $request);

        return response()->view(
            'laravel-biopage::show',
            $this->viewModelBuilder->build($cachedPage),
            200,
        );
    }

    private function dispatchViewTrackingJob(CachedBioPage $cachedPage, Request $request): void
    {
        /** @var array<string, mixed> $headers */
        $headers = $request->headers->all();

        $referrer = $request->header('referer');
        $referrerUrl = is_string($referrer) ? $referrer : null;

        $job = new ProcessBioPageViewJob([
            'bio_page_id' => $cachedPage->id,
            'handle' => $cachedPage->handle,
            'campaign_id' => $cachedPage->campaignId,
            'tenant_id' => $cachedPage->tenantId,
            'ip_hash' => $this->engine->buildIpHash($request),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'headers' => $headers,
            'referrer' => $referrerUrl,
            'is_qr_scan' => $this->engine->isQrScan($request),
            'viewed_at' => now()->toIso8601String(),
        ]);

        $queueConnection = config('laravel-biopage.queue.connection');
        if (is_string($queueConnection) && $queueConnection !== '') {
            $job->onConnection($queueConnection);
        }

        $queueName = config('laravel-biopage.queue.name');
        if (is_string($queueName) && $queueName !== '') {
            $job->onQueue($queueName);
        }

        dispatch($job);
    }
}
