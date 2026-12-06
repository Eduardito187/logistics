<?php

declare(strict_types=1);

use Logistics\Planning\Infrastructure\Adapter\RepresentativeBox;

it('takes the maximum per axis across the shipment lines', function (): void {
    $box = RepresentativeBox::maxPerAxis([
        ['lengthCm' => 100.0, 'widthCm' => 40.0, 'heightCm' => 30.0],
        ['lengthCm' => 80.0, 'widthCm' => 60.0, 'heightCm' => 20.0],
    ]);

    // Máximo independiente por eje: la pieza más difícil de encajar en cada dimensión.
    expect($box)->toBe(['lengthCm' => 100.0, 'widthCm' => 60.0, 'heightCm' => 30.0]);
});

it('ignores axes a line does not provide (null) but still takes the max of the rest', function (): void {
    $box = RepresentativeBox::maxPerAxis([
        ['lengthCm' => 50.0, 'widthCm' => null, 'heightCm' => 10.0],
        ['lengthCm' => null, 'widthCm' => 70.0, 'heightCm' => 25.0],
    ]);

    expect($box)->toBe(['lengthCm' => 50.0, 'widthCm' => 70.0, 'heightCm' => 25.0]);
});

it('leaves an axis null when no line provides it', function (): void {
    $box = RepresentativeBox::maxPerAxis([
        ['lengthCm' => 50.0, 'widthCm' => null, 'heightCm' => null],
        ['lengthCm' => 60.0, 'widthCm' => null, 'heightCm' => null],
    ]);

    expect($box)->toBe(['lengthCm' => 60.0, 'widthCm' => null, 'heightCm' => null]);
});

it('returns all null when no line has any dimension (degrades to the kg/m3 heuristic)', function (): void {
    $box = RepresentativeBox::maxPerAxis([
        ['lengthCm' => null, 'widthCm' => null, 'heightCm' => null],
    ]);

    expect($box)->toBe(['lengthCm' => null, 'widthCm' => null, 'heightCm' => null]);
});

it('returns all null for a shipment with no lines', function (): void {
    expect(RepresentativeBox::maxPerAxis([]))
        ->toBe(['lengthCm' => null, 'widthCm' => null, 'heightCm' => null]);
});

it('ignores non-positive measures as invalid dimensions', function (): void {
    $box = RepresentativeBox::maxPerAxis([
        ['lengthCm' => 0.0, 'widthCm' => -5.0, 'heightCm' => 15.0],
        ['lengthCm' => 40.0, 'widthCm' => null, 'heightCm' => 0.0],
    ]);

    expect($box)->toBe(['lengthCm' => 40.0, 'widthCm' => null, 'heightCm' => 15.0]);
});
