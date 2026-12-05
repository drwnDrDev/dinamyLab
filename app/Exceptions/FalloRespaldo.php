<?php

namespace App\Exceptions;

use RuntimeException;

/** Mensaje controlado apto para mostrar al administrador, sin SQL ni credenciales. */
class FalloRespaldo extends RuntimeException {}
