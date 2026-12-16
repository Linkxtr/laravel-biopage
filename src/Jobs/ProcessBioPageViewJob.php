<?php

declare(strict_types=1);

namespace Linkxtr\Biopage\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Linkxtr\Biopage\Models\BioPage;
use Linkxtr\Biopage\Models\BioPageView;
use Linkxtr\Links\Contracts\DeviceDetectorContract;
use Linkxtr\Links\Contracts\GeoDetectorContract;

/**
 * Asynchronous job that enriches and persists bio page view analytics.
 */
final class ProcessBioPageViewJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * @param  array{
     *     bio_page_id: int,
     *     handle: string,
     *     campaign_id: ?int,
     *     tenant_id: ?string,
     *     ip_hash: string,
     *     ip_address: ?string,
     *     user_agent: ?string,
     *     headers: array<string, mixed>,
     *     referrer: ?string,
     *     is_qr_scan: bool,
     *     viewed_at: string
     * }  $payload
     */
    public function __construct(
        public array $payload,
    ) {}

    /**
     * Enrich visitor GeoIP/device data, insert view record, and increment views_count.
     */
    public function handle(
        GeoDetectorContract $geoDetector,
        DeviceDetectorContract $deviceDetector,
    ): void {
        $geo = $geoDetector->detect($this->payload['headers'], $this->payload['ip_address']);
        $device = $deviceDetector->detect($this->payload['user_agent'] ?? '');
        $referrerDomain = $this->extractReferrerDomain($this->payload['referrer']);

        DB::transaction(function () use ($geo, $device, $referrerDomain): void {
            BioPageView::query()->create([
                'bio_page_id' => $this->payload['bio_page_id'],
                'campaign_id' => $this->payload['campaign_id'],
                'tenant_id' => $this->payload['tenant_id'],
                'ip_hash' => $this->payload['ip_hash'],
                'country_code' => $geo->countryCode,
                'city' => $geo->city,
                'device_type' => $device->deviceType->value,
                'os' => $device->os,
                'browser' => $device->browser,
                'referrer_domain' => $referrerDomain,
                'referrer_url' => $this->payload['referrer'],
                'is_robot' => $device->isRobot,
                'is_qr_scan' => $this->payload['is_qr_scan'],
                'created_at' => $this->payload['viewed_at'],
            ]);

            BioPage::query()
                ->where('id', $this->payload['bio_page_id'])
                ->increment('views_count');
        });
    }

    private function extractReferrerDomain(?string $referrer): ?string
    {
        if ($referrer === null) {
            return null;
        }

        $host = parse_url($referrer, PHP_URL_HOST);

        return is_string($host) ? strtolower($host) : null;
    }
}
