<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An Authentik sign-in or account connection that must not go through. The message is shown to the person.
 */
class AuthentikLoginRefused extends RuntimeException {}
