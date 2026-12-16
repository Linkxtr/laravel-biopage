<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;
use Linkxtr\Biopage\BioPageServiceProvider;

arch()->preset()->php();
arch()->preset()->security();

arch()
    ->expect('Linkxtr\Biopage')
    ->toUseStrictTypes()
    ->not->toUse(['die', 'dd', 'dump', 'ray']);

arch()
    ->expect('Linkxtr\Biopage\Contracts')
    ->toBeInterfaces()
    ->toHaveSuffix('Contract');

arch()
    ->expect('Linkxtr\Biopage\DTOs')
    ->toBeClasses()
    ->toBeFinal()
    ->toBeReadonly();

arch()
    ->expect('Linkxtr\Biopage\Enums')
    ->toBeEnums();

arch()
    ->expect('Linkxtr\Biopage\Exceptions')
    ->toBeClasses()
    ->toBeFinal()
    ->toExtend(RuntimeException::class)
    ->toHaveSuffix('Exception');

arch()
    ->expect('Linkxtr\Biopage\Facades')
    ->toBeClasses()
    ->toBeFinal()
    ->toExtend(Facade::class);

arch()
    ->expect('Linkxtr\Biopage\Http\Controllers')
    ->toBeClasses()
    ->toBeFinal()
    ->toExtend(Controller::class)
    ->toHaveSuffix('Controller');

arch()
    ->expect('Linkxtr\Biopage\Jobs')
    ->toBeClasses()
    ->toBeFinal()
    ->toImplement(ShouldQueue::class)
    ->toHaveSuffix('Job');

arch()
    ->expect('Linkxtr\Biopage\Models')
    ->toBeClasses()
    ->ignoring('Linkxtr\Biopage\Models\Concerns');

arch()
    ->expect('Linkxtr\Biopage\Models')
    ->toBeFinal()
    ->ignoring('Linkxtr\Biopage\Models\Concerns');

arch()
    ->expect('Linkxtr\Biopage\Models')
    ->toExtend(Model::class)
    ->ignoring('Linkxtr\Biopage\Models\Concerns');

arch()
    ->expect('Linkxtr\Biopage\Models\Concerns')
    ->toBeTraits()
    ->toOnlyBeUsedIn('Linkxtr\Biopage\Models');

arch()
    ->expect(BioPageServiceProvider::class)
    ->toBeClasses()
    ->toBeFinal()
    ->toHaveSuffix('ServiceProvider')
    ->toExtend(ServiceProvider::class)
    ->toHaveMethod('boot')
    ->toHaveMethod('register');
