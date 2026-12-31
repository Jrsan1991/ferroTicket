<?php

use App\Rules\DocumentoIdentidad;

it('accepts an ID number whose check digit matches', function (string $cedula) {
    expect(DocumentoIdentidad::esCedulaValida($cedula))->toBeTrue();
})->with(['1710034065', '1100000007', '0102030400', '3000000004']);

it('rejects an ID number that cannot exist', function (string $cedula) {
    expect(DocumentoIdentidad::esCedulaValida($cedula))->toBeFalse();
})->with([
    'wrong check digit' => '1710034064',
    'unknown province' => '2500000001',
    'third digit of a company' => '1760000001',
    'nine digits' => '171003406',
    'eleven digits' => '17100340655',
    'letters' => '17100340A5',
    'empty' => '',
]);
