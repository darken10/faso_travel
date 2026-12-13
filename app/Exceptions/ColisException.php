<?php

namespace App\Exceptions;

use DomainException;

/** Étape refusée sur un colis. Le message est destiné à l'agent, tel quel. */
class ColisException extends DomainException {}
