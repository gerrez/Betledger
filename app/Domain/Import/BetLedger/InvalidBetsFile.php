<?php

namespace App\Domain\Import\BetLedger;

use RuntimeException;

/**
 * The file can't be read as a BetLedger export at all (as opposed to a single bet that
 * can't be imported). The message is meant for the user.
 */
final class InvalidBetsFile extends RuntimeException {}
