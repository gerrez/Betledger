<?php

namespace App\Domain\Import\BetLedger;

enum BetOutcome: string
{
    /** The bet is created. */
    case Import = 'import';

    /** Nothing to import: the bet was imported before. */
    case Skip = 'skip';

    /** The bet can't be imported as it is, e.g. its bookmaker doesn't exist. */
    case Error = 'error';
}
