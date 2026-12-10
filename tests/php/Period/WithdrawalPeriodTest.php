<?php

declare(strict_types=1);

namespace SilverShop\Withdrawal\Tests\Period;

use PHPUnit\Framework\Attributes\DataProvider;
use SilverShop\Withdrawal\Period\WithdrawalPeriod;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;

/**
 * Counting days as Regulation 1182/71 does.
 */
class WithdrawalPeriodTest extends SapphireTest
{
    private string $phpTimezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->phpTimezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Amsterdam');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->phpTimezone);
        parent::tearDown();
    }

    #[DataProvider('periods')]
    public function testLastDay(string $event, int $days, string $end): void
    {
        $this->assertSame($end . ' 23:59:59', WithdrawalPeriod::create()->end($event, $days)->format('Y-m-d H:i:s'));
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function periods(): array
    {
        return [
            // Monday 30 November + 14 = Monday 14 December.
            'an ordinary day' => ['2026-11-30 10:15:00', 14, '2026-12-14'],
            'just after midnight is the same day' => ['2026-11-30 00:00:01', 14, '2026-12-14'],
            'just before midnight too' => ['2026-11-30 23:59:59', 14, '2026-12-14'],
            'a date without a time' => ['2026-11-30', 14, '2026-12-14'],
            'last day on a Saturday' => ['2026-11-28 12:00:00', 14, '2026-12-14'],
            'last day on a Sunday' => ['2026-11-29 12:00:00', 14, '2026-12-14'],
            'last day on a Friday' => ['2026-11-27 12:00:00', 14, '2026-12-11'],
            // 25 December is a Friday, 26 a Saturday, 27 a Sunday.
            'Christmas Day' => ['2026-12-11 12:00:00', 14, '2026-12-28'],
            'the last day before Christmas' => ['2026-12-10 12:00:00', 14, '2026-12-24'],
            // In 2024 Christmas Day was a Wednesday, and Boxing Day a Thursday.
            'both days of Christmas in the week' => ['2024-12-11 12:00:00', 14, '2024-12-27'],
            'New Year, across the year' => ['2026-12-18 12:00:00', 14, '2027-01-04'],
            // Good Friday 26 March 2027 up to and including Easter Monday; summer time starts on the 28th.
            'Good Friday' => ['2027-03-12 12:00:00', 14, '2027-03-30'],
            'Easter Sunday' => ['2027-03-14 12:00:00', 14, '2027-03-30'],
            'Ascension Day' => ['2027-04-22 12:00:00', 14, '2027-05-07'],
            'Whit Monday' => ['2027-05-03 12:00:00', 14, '2027-05-18'],
            'summer time starts in between' => ['2026-03-18 23:30:00', 14, '2026-04-01'],
            'winter time starts in between' => ['2026-10-20 23:30:00', 14, '2026-11-03'],
            '28 days after sending' => ['2026-11-16 09:00:00', 28, '2026-12-14'],
            'a leap day in between' => ['2028-02-21 09:00:00', 14, '2028-03-06'],
        ];
    }

    public function testEasterSunday(): void
    {
        $period = WithdrawalPeriod::create();
        $known = [2024 => '03-31', 2025 => '04-20', 2026 => '04-05', 2027 => '03-28', 2028 => '04-16', 2038 => '04-25'];
        foreach ($known as $year => $date) {
            $this->assertSame($year . '-' . $date, $period->easterSunday($year)->format('Y-m-d'));
        }
    }

    /**
     * Every period in some years: never shorter than the days themselves, never ending on a day off, and never moved
     * further than to the next working day.
     */
    public function testNeverTooShort(): void
    {
        $period = WithdrawalPeriod::create();
        $day = new \DateTimeImmutable('2026-01-01 15:00:00');
        for ($i = 0; $i < 1500; $i++, $day = $day->modify('+1 day')) {
            $end = $period->end($day->format('Y-m-d H:i:s'), 14);
            $least = $day->modify('+14 days')->format('Y-m-d');
            $this->assertGreaterThanOrEqual($least, $end->format('Y-m-d'));
            $this->assertTrue($period->isWorkingDay($end), $end->format('Y-m-d'));
            $skipped = new \DateTimeImmutable($least . ' 12:00:00');
            for (; $skipped->format('Y-m-d') < $end->format('Y-m-d'); $skipped = $skipped->modify('+1 day')) {
                $this->assertFalse($period->isWorkingDay($skipped), $skipped->format('Y-m-d'));
            }
        }
    }

    /**
     * The days that the EU published for 2026 (C/2025/6771) for the countries in the default settings.
     */
    public function testOfficialHolidaysOf2026(): void
    {
        $official = [
            'BE' => '1.1, 6.4, 1.5, 14.5, 25.5, 21.7, 2.11, 11.11, 25.12',
            'DE' => '1.1, 3.4, 6.4, 1.5, 14.5, 25.5, 3.10, 25.12, 26.12',
            'ES' => '1.1, 6.1, 3.4, 1.5, 15.8, 12.10, 8.12, 25.12',
            'FR' => '1.1, 6.4, 1.5, 8.5, 14.5, 25.5, 14.7, 15.8, 1.11, 11.11, 25.12',
            'IT' => '1.1, 3.4, 6.4, 1.5, 14.5, 25.5, 21.7, 15.8, 4.10, 1.11, 25.12, 26.12',
            'LU' => '1.1, 6.4, 1.5, 9.5, 14.5, 25.5, 23.6, 15.8, 1.11, 25.12, 26.12',
            'NL' => '1.1, 3.4, 5.4, 6.4, 27.4, 5.5, 14.5, 24.5, 25.5, 25.12, 26.12',
            'AT' => '1.1, 6.1, 6.4, 1.5, 14.5, 25.5, 4.6, 15.8, 26.10, 1.11, 8.12, 25.12, 26.12',
        ];
        foreach ($official as $country => $dates) {
            foreach (explode(', ', $dates) as $date) {
                $day = new \DateTimeImmutable(implode('-', array_reverse(explode('.', $date . '.2026'))));
                $this->assertTrue(WithdrawalPeriod::create()->isHoliday($day), $country . ' ' . $date);
            }
        }
    }

    public function testHolidaysAreSettings(): void
    {
        Config::modify()->merge(WithdrawalPeriod::class, 'fixed_holidays', ['10-26' => false]);
        Config::modify()->merge(WithdrawalPeriod::class, 'single_holidays', ['2026-10-27' => true]);
        $period = WithdrawalPeriod::create();

        $this->assertSame('2026-10-26', $period->end('2026-10-10', 14)->format('Y-m-d'));
        $this->assertSame('2026-10-28', $period->end('2026-10-13', 14)->format('Y-m-d'));

        Config::modify()->merge(WithdrawalPeriod::class, 'easter_holidays', ['good_friday' => false]);
        $this->assertSame('2027-03-26', $period->end('2027-03-12', 14)->format('Y-m-d'));
    }

    /**
     * A server in UTC, a shop in Amsterdam: an order at half past midnight belongs to the new day.
     */
    public function testShopInAnotherTimezoneThanTheServer(): void
    {
        date_default_timezone_set('UTC');
        $stored = '2026-11-30 23:30:00'; // 00:30 on 1 December in Amsterdam

        $this->assertSame('2026-12-14', WithdrawalPeriod::create()->end($stored, 14)->format('Y-m-d'));

        Config::modify()->set(WithdrawalPeriod::class, 'timezone', 'Europe/Amsterdam');
        $end = WithdrawalPeriod::create()->end($stored, 14);
        $this->assertSame('2026-12-15 23:59:59 +01:00', $end->format('Y-m-d H:i:s P'));
        $this->assertSame('2026-12-15 22:59:59', gmdate('Y-m-d H:i:s', $end->getTimestamp()));
    }

    public function testEndInSummerTime(): void
    {
        $end = WithdrawalPeriod::create()->end('2026-03-18 12:00:00', 14);
        $this->assertSame('2026-04-01 23:59:59 +02:00', $end->format('Y-m-d H:i:s P'));
    }
}
