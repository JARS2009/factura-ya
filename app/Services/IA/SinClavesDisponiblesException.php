<?php

declare(strict_types=1);

namespace App\Services\IA;

use RuntimeException;

/**
 * Todas las claves de IA están agotadas, inactivas o fallando.
 */
class SinClavesDisponiblesException extends RuntimeException {}
