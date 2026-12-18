<?php

namespace App\Domain\Telegram\Exceptions;

use RuntimeException;

/**
 * Update dont la forme ne permet pas de le traiter. Le message décrit le
 * champ manquant, jamais son contenu (INV-4).
 */
class MalformedUpdate extends RuntimeException {}
