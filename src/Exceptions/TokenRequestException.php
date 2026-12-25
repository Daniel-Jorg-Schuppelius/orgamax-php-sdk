<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TokenRequestException.php
 * License      : MIT License
 * License Uri  : https://opensource.org/license/mit
 */

declare(strict_types=1);

namespace Orgamax\Exceptions;

use APIToolkit\Exceptions\UnauthorizedException;

/**
 * Es gibt kein Token: Zugangsdaten fehlen, die Auth-Route hat sie abgelehnt
 * oder kein Token geliefert. getPrevious() nennt den Grund.
 *
 * Eine nicht erreichbare Auth-Route ist kein solcher Fall; deren Fehler kommt
 * unverändert beim Aufrufer an.
 */
class TokenRequestException extends UnauthorizedException {}
