<?php

declare(strict_types=1);

use Linkxtr\Biopage\Exceptions\BioPageArchivedException;
use Linkxtr\Biopage\Exceptions\BioPageNotFoundException;
use Linkxtr\Biopage\Exceptions\InvalidBioPageException;
use Linkxtr\Biopage\Exceptions\InvalidBlockException;
use Linkxtr\Biopage\Exceptions\InvalidHandleException;
use Linkxtr\Biopage\Exceptions\InvalidThemeException;

covers([
    BioPageArchivedException::class,
    BioPageNotFoundException::class,
    InvalidBioPageException::class,
    InvalidBlockException::class,
    InvalidHandleException::class,
    InvalidThemeException::class,
]);

test('all package exceptions extend runtime exception with distinct classes', function (): void {
    $exceptions = [
        new BioPageNotFoundException('not found'),
        new BioPageArchivedException('archived'),
        new InvalidBioPageException('invalid page'),
        new InvalidBlockException('invalid block'),
        new InvalidHandleException('invalid handle'),
        new InvalidThemeException('invalid theme'),
    ];

    foreach ($exceptions as $exception) {
        expect($exception)->toBeInstanceOf(RuntimeException::class)
            ->and($exception->getMessage())->not->toBeEmpty();
    }
});
