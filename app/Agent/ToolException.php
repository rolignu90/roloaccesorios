<?php

namespace App\Agent;

use RuntimeException;

/**
 * Error que se le devuelve a la IA tal cual (validación, permiso, dato no encontrado).
 */
class ToolException extends RuntimeException
{
}
