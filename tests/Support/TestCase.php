<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Linkxtr\Biopage\BioPageServiceProvider;
use Linkxtr\Biopage\Facades\BioPages;
use Linkxtr\Links\Facades\Links;
use Linkxtr\Links\LinksServiceProvider;
use Linkxtr\QrCode\Facades\QrCode;
use Linkxtr\QrCode\QrCodeServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        $linksMigration = require __DIR__.'/../../vendor/linkxtr/laravel-links/database/migrations/create_laravel_links_tables.php.stub';
        $linksMigration->up();

        $biopageMigration = require __DIR__.'/../../database/migrations/create_laravel_biopage_tables.php.stub';
        $biopageMigration->up();

        Schema::create('fake_owners', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
    }

    protected function getPackageProviders($app): array
    {
        return [
            LinksServiceProvider::class,
            QrCodeServiceProvider::class,
            BioPageServiceProvider::class,
        ];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Links' => Links::class,
            'QrCode' => QrCode::class,
            'BioPages' => BioPages::class,
        ];
    }
}
