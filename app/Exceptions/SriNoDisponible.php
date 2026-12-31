<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * El SRI no respondió o no está disponible: el comprobante debe reintentarse más tarde.
 */
class SriNoDisponible extends RuntimeException {}
