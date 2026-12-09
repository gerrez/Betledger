<?php

namespace App\Domain\Import\BetLedger;

use RuntimeException;

/**
 * One bet of the file can't be imported as it is. BetLedgerImport reports it as an error
 * for that bet and carries on with the others; the message is meant for the user.
 *
 * @internal
 */
final class InvalidBet extends RuntimeException {}
