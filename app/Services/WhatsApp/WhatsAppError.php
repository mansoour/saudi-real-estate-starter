<?php

namespace App\Services\WhatsApp;

use RuntimeException;

/**
 * YCloud or WhatsApp refused a message: the reason as they gave it (outside the 24-hour
 * window, an unknown template, a wrong key…).
 */
class WhatsAppError extends RuntimeException {}
