<?php

namespace App\Exceptions;

use DomainException;

/** Geste refusé sur un car ou un départ. Le message peut être affiché tel quel. */
class ParcException extends DomainException {}
