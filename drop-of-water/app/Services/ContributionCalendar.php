<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Dates;

/**
 * Answers two questions about one member and one date:
 *   1. Is a contribution expected that day?
 *   2. How much is it?
 *
 * Pure data in, no database access, so it is easy to test. All histories are
 * versioned: a rate or policy change applies from its date and leaves earlier
 * days as they were.
 */
final class ContributionCalendar
{
    /** @var array<int,array{from:string,amount:int,created:string,superseded:?string}> */
    private array $rates;
    /** @var array<int,array{from:string,active:bool}> */
    private array $statuses;
    /** @var array<int,array{from:string,days:int[],holidays:bool}> */
    private array $policies;
    /** @var array<string,true> */
    private array $holidays;

    /** All lists must be ordered by date then ID (oldest first). */
    public function __construct(array $rates, array $statuses, array $policies = [], array $holidays = [])
    {
        $this->rates = $rates;
        $this->statuses = $statuses;
        $this->policies = $policies;
        $this->holidays = array_fill_keys($holidays, true);
    }

    /**
     * Daily amount in pesewas for $date.
     *
     * $asOf limits the answer to rates known at that moment. It is used when a
     * reversal re-applies an older payment: days bought at GH₵10 stay at GH₵10
     * even if the rate has since gone up.
     */
    public function rateOn(string $date, ?string $asOf = null): int
    {
        $amount = 0;
        foreach ($this->rates as $rate) {
            $known = $asOf === null
                ? $rate['superseded'] === null
                : $rate['created'] <= $asOf && ($rate['superseded'] === null || $rate['superseded'] > $asOf);
            if (!$known) {
                continue;
            }
            // The earliest rate also covers days before it, so a rate always exists.
            if ($amount === 0 || $rate['from'] <= $date) {
                $amount = $rate['amount'];
            }
        }
        if ($amount <= 0) {
            throw new \LogicException('No contribution rate is set for this member.');
        }
        return $amount;
    }

    public function activeOn(string $date): bool
    {
        $active = true;
        foreach ($this->statuses as $status) {
            if ($status['from'] <= $date) {
                $active = $status['active'];
            }
        }
        return $active;
    }

    /** Weekday and holiday policy only. The default policy counts every day. */
    public function countsOn(string $date): bool
    {
        $policy = null;
        foreach ($this->policies as $row) {
            if ($row['from'] <= $date) {
                $policy = $row;
            }
        }
        if ($policy === null) {
            return true;
        }
        return in_array(Dates::weekday($date), $policy['days'], true)
            && ($policy['holidays'] || !isset($this->holidays[$date]));
    }

    public function isDue(string $date): bool
    {
        return $this->activeOn($date) && $this->countsOn($date);
    }
}
