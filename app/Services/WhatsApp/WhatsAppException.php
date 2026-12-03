<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use RuntimeException;

/** El servicio de WhatsApp no está configurado o no pudo enviar el mensaje. */
class WhatsAppException extends RuntimeException {}
