<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Period;

use DateTimeImmutable;
use DateTimeZone;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;

/**
 * The end of a period in days, counted as Regulation (EEC, Euratom) No 1182/71 does (Article 3):
 *
 *  - the day of the event itself doesn't count;
 *  - the last day counts in full, until midnight;
 *  - a last day on a Saturday, Sunday or public holiday moves to the next working day.
 *
 * The holidays come from settings, without a service or package that can be unavailable or out of date. The default is
 * every national holiday of the Netherlands, Belgium, Luxembourg, Germany, Austria, France, Italy and Spain together,
 * for every shop. So the period is sometimes a day longer than the law asks, and never shorter in those countries.
 */
class WithdrawalPeriod
{
    use Configurable;
    use Injectable;

    /**
     * The time zone in which the shop's days begin and end, such as 'Europe/Amsterdam'. Empty = PHP's own. Needed when
     * the server runs in another zone than the shop (UTC, for example).
     */
    private static string $timezone = '';

    /**
     * Holidays on a fixed date, 'MM-DD' => true. Set one to false to leave it out.
     *
     * @var array<string, bool>
     */
    private static array $fixed_holidays = [];

    /**
     * Holidays that move with Easter: name => number of days after Easter Sunday. Set one to false to leave it out.
     *
     * @var array<string, int|false>
     */
    private static array $easter_holidays = [];

    /**
     * Holidays in one year only, 'YYYY-MM-DD' => true.
     *
     * @var array<string, bool>
     */
    private static array $single_holidays = [];

    /**
     * The last moment of a period of $days days after $event. $event is a stored value, so in PHP's own time zone; the
     * result is in the shop's time zone.
     */
    public function end(string $event, int $days): DateTimeImmutable
    {
        $end = $this->day($event)->modify(sprintf('+%d days', max(0, $days)));
        // The limit only matters when the settings leave no working day at all.
        for ($moved = 0; $moved < 60 && !$this->isWorkingDay($end); $moved++) {
            $end = $end->modify('+1 day');
        }

        return $end->setTime(23, 59, 59);
    }

    /** A stored moment on the shop's clock. */
    public function local(string $event): DateTimeImmutable
    {
        return (new DateTimeImmutable($event))->setTimezone($this->timezone());
    }

    /**
     * The day of a stored moment in the shop's time zone, at noon: far from midnight and from a change of the clock.
     */
    public function day(string $event): DateTimeImmutable
    {
        return $this->local($event)->setTime(12, 0);
    }

    public function isWorkingDay(DateTimeImmutable $day): bool
    {
        return (int) $day->format('N') < 6 && !$this->isHoliday($day);
    }

    public function isHoliday(DateTimeImmutable $day): bool
    {
        $fixed = (array) static::config()->get('fixed_holidays');
        $single = (array) static::config()->get('single_holidays');
        if (!empty($fixed[$day->format('m-d')]) || !empty($single[$day->format('Y-m-d')])) {
            return true;
        }

        $easter = $this->easterSunday((int) $day->format('Y'));
        foreach ((array) static::config()->get('easter_holidays') as $offset) {
            if (
                is_int($offset)
                && $easter->modify(sprintf('%+d days', $offset))->format('Y-m-d') === $day->format('Y-m-d')
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Easter Sunday in the Gregorian calendar (Meeus/Jones/Butcher). PHP's easter_date() needs an extension.
     */
    public function easterSunday(int $year): DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return (new DateTimeImmutable('now', $this->timezone()))
            ->setDate($year, intdiv($n, 31), $n % 31 + 1)
            ->setTime(12, 0);
    }

    public function timezone(): DateTimeZone
    {
        return new DateTimeZone((string) static::config()->get('timezone') ?: date_default_timezone_get());
    }
}
