<?php

namespace App\Exceptions;

use RuntimeException;

/** Ce que le voyageur veut surveiller est déjà disponible, ou n'arrivera plus. */
class AlerteInutileException extends RuntimeException {}
