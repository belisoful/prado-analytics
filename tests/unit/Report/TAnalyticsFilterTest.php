<?php

namespace belisoful\Analytics\Test\Unit\Report;

use belisoful\Analytics\Collect\TAnalyticsText;
use belisoful\Analytics\Report\TAnalyticsFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prado\Exceptions\TInvalidDataValueException;

class TAnalyticsFilterTest extends TestCase
{
	/** 2026-09-29, the day of the suite's reference time. */
	private const TODAY = 20725;

	public function testAFilterIsARangeOfDaysWithBothEndsIncluded(): void
	{
		$filter = new TAnalyticsFilter(20719, 20725);
		$this->assertSame(20719, $filter->getFrom());
		$this->assertSame(20725, $filter->getTo());
		$this->assertSame(7, $filter->getLength());
		$this->assertSame([], $filter->getDimensions());
	}

	public function testARangeOfOneDay(): void
	{
		$filter = new TAnalyticsFilter(20725, 20725);
		$this->assertSame(20725, $filter->getFrom());
		$this->assertSame(20725, $filter->getTo());
		$this->assertSame(1, $filter->getLength());
	}

	public function testARangeThatEndsBeforeItBeginsIsRefused(): void
	{
		try {
			new TAnalyticsFilter(20725, 20724);
			$this->fail('A range that ends before it begins is taken.');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame('analytics_range_invalid', $e->getErrorCode());
			$this->assertStringContainsString("'2026-09-29..2026-09-28' is no range of days", $e->getMessage());
		}
	}

	public function testTheLongestRangeIsMaxDays(): void
	{
		$this->assertSame(3660, TAnalyticsFilter::MAX_DAYS);
		$longest = new TAnalyticsFilter(self::TODAY - 3659, self::TODAY);
		$this->assertSame(3660, $longest->getLength());
		try {
			new TAnalyticsFilter(self::TODAY - 3660, self::TODAY);
			$this->fail('A range of 3661 days is taken.');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame('analytics_range_invalid', $e->getErrorCode());
		}
	}

	public function testDimensionsKeepTheValuesSessionsMustHave(): void
	{
		$filter = new TAnalyticsFilter(1, 2, ['device' => 'mobile', 'channel' => 'Organic Search', 'path' => '/pricing']);
		$this->assertSame(['device' => 'mobile', 'channel' => 'Organic Search', 'path' => '/pricing'], $filter->getDimensions());
	}

	public function testAnEmptyOrNonScalarDimensionValueIsIgnored(): void
	{
		$filter = new TAnalyticsFilter(1, 2, [
			'device' => '',
			'browser' => null,
			'os' => ['Windows'],
			'country' => new \stdClass(),
			'language' => false,
			'channel' => 'Direct',
		]);
		$this->assertSame(['channel' => 'Direct'], $filter->getDimensions());
	}

	public function testAScalarDimensionValueIsKeptAsText(): void
	{
		$filter = new TAnalyticsFilter(1, 2, ['hour' => 9, 'visitor_type' => true, 'user' => 1.5, 'entry' => '0', 7 => 'x']);
		$this->assertSame(['hour' => '9', 'visitor_type' => '1', 'user' => '1.5', 'entry' => '0', '7' => 'x'], $filter->getDimensions());
	}

	public function testADimensionValueIsCutTo255Bytes(): void
	{
		$filter = new TAnalyticsFilter(1, 2, ['path' => '/' . \str_repeat('a', 300), 'entry' => \str_repeat('b', 255)]);
		$this->assertSame('/' . \str_repeat('a', 254), $filter->getDimensions()['path']);
		$this->assertSame(\str_repeat('b', 255), $filter->getDimensions()['entry']);
	}

	public function testADimensionValueIsCutAfterTheLastWholeCharacterThatFits(): void
	{
		// 'é' is two bytes: 255 bytes hold 127 of them and no half, as the columns are cut.
		$filter = new TAnalyticsFilter(1, 2, ['path' => \str_repeat('é', 200)]);
		$this->assertSame(\str_repeat('é', 127), $filter->getDimensions()['path']);
		$this->assertSame(TAnalyticsText::clean(\str_repeat('é', 200)), $filter->getDimensions()['path']);
	}

	/**
	 * @return array<string, array{string, int, int}> range, the first day, the last day
	 */
	public static function provideRanges(): array
	{
		return [
			'today' => ['today', 20725, 20725],
			'yesterday' => ['yesterday', 20724, 20724],
			'one day' => ['1d', 20725, 20725],
			'seven days ending today' => ['7d', 20719, 20725],
			'28 days' => ['28d', 20698, 20725],
			'90 days' => ['90d', 20636, 20725],
			'the longest in days' => ['3660d', 17066, 20725],
			'one month of 30 days' => ['1m', 20696, 20725],
			'twelve months of 30 days' => ['12m', 20366, 20725],
			'the longest in months' => ['122m', 17066, 20725],
			'the month to date' => ['mtd', 20697, 20725],
			'the year to date' => ['ytd', 20454, 20725],
			'two dates' => ['2026-11-01..2026-11-30', 20758, 20787],
			'one date' => ['2026-11-05', 20762, 20762],
			'the same date twice' => ['2026-09-29..2026-09-29', 20725, 20725],
			'a leap day' => ['2024-02-29', 19782, 19782],
			'the first day' => ['1970-01-01', 0, 0],
			'a date before the first day' => ['1969-12-31', -1, -1],
			'empty is the default of 28 days' => ['', 20698, 20725],
			'white space is the default' => ["  \t", 20698, 20725],
			'capitals' => ['TODAY', 20725, 20725],
			'capitals of a unit' => ['7D', 20719, 20725],
			'capitals of a keyword' => ['MTD', 20697, 20725],
			'spaces around' => ['  7d  ', 20719, 20725],
			'leading zeros' => ['007d', 20719, 20725],
		];
	}

	#[DataProvider('provideRanges')]
	public function testFromRangeReadsARange(string $range, int $from, int $to): void
	{
		$filter = TAnalyticsFilter::fromRange($range, self::TODAY);
		$this->assertSame($from, $filter->getFrom());
		$this->assertSame($to, $filter->getTo());
		$this->assertSame([], $filter->getDimensions());
	}

	public function testTheDefaultRangeIs28Days(): void
	{
		$this->assertSame('28d', TAnalyticsFilter::DEFAULT_RANGE);
		$this->assertSame(28, TAnalyticsFilter::fromRange('', self::TODAY)->getLength());
	}

	public function testTheMonthAndTheYearToDateOnTheirFirstDayAreThatDay(): void
	{
		// 2026-09-01 and 2026-01-01.
		$this->assertSame(1, TAnalyticsFilter::fromRange('mtd', 20697)->getLength());
		$this->assertSame(20697, TAnalyticsFilter::fromRange('mtd', 20697)->getFrom());
		$this->assertSame(1, TAnalyticsFilter::fromRange('ytd', 20454)->getLength());
		// 2025-12-31 is the last day of its month and of its year.
		$this->assertSame(31, TAnalyticsFilter::fromRange('mtd', 20453)->getLength());
		$this->assertSame(365, TAnalyticsFilter::fromRange('ytd', 20453)->getLength());
		// 2024-12-31 ends a leap year.
		$this->assertSame(366, TAnalyticsFilter::fromRange('ytd', 20088)->getLength());
	}

	public function testFromRangeKeepsTheDimensions(): void
	{
		$filter = TAnalyticsFilter::fromRange('28d', self::TODAY, ['device' => 'mobile', 'channel' => 'Organic Search', 'os' => '']);
		$this->assertSame(['device' => 'mobile', 'channel' => 'Organic Search'], $filter->getDimensions());
		foreach (['today', 'yesterday', 'mtd', 'ytd', '2026-09-01', '2026-09-01..2026-09-02'] as $range) {
			$this->assertSame(['device' => 'mobile'], TAnalyticsFilter::fromRange($range, self::TODAY, ['device' => 'mobile'])->getDimensions(), $range);
		}
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provideInvalidRanges(): array
	{
		return [
			'a word' => ['lastweek'],
			'no days' => ['0d'],
			'no months' => ['0m'],
			'a negative number' => ['-7d'],
			'another unit' => ['7w'],
			'no number' => ['d'],
			'no unit' => ['7'],
			'five digits' => ['10000d'],
			'a fraction' => ['1.5d'],
			'more days than the longest range' => ['3661d'],
			'more months than the longest range' => ['123m'],
			'a date that is no calendar date' => ['2026-02-30'],
			'a month that does not exist' => ['2026-13-01'],
			'a day of zero' => ['2026-09-00'],
			'a leap day in a year that has none' => ['2026-02-29'],
			'a date without leading zeros' => ['2026-9-5'],
			'a date in another order' => ['29-09-2026'],
			'a date with a time' => ['2026-09-29 12:00'],
			'a range whose end is no date' => ['2026-09-01..2026-09-31'],
			'a range whose start is no date' => ['2026-02-30..2026-09-01'],
			'a range that ends before it begins' => ['2026-11-30..2026-11-01'],
			'a range with one dot' => ['2026-11-01.2026-11-30'],
			'a range with three dates' => ['2026-11-01..2026-11-10..2026-11-30'],
			'a range with no end' => ['2026-11-01..'],
			'a range longer than the longest' => ['2010-01-01..2026-09-29'],
			'two ranges' => ["7d\n28d"],
		];
	}

	#[DataProvider('provideInvalidRanges')]
	public function testFromRangeRefusesTextThatIsNoRange(string $range): void
	{
		try {
			TAnalyticsFilter::fromRange($range, self::TODAY);
			$this->fail('The range ' . $range . ' is taken.');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame('analytics_range_invalid', $e->getErrorCode());
			$this->assertStringContainsString('is no range of days', $e->getMessage());
		}
	}

	public function testTheMessageOfARefusedRangeNamesIt(): void
	{
		$this->expectException(TInvalidDataValueException::class);
		$this->expectExceptionMessage("'lastweek' is no range of days; use a form such as 'today', '7d', '12m', 'mtd' or '2026-11-01..2026-11-30'.");
		TAnalyticsFilter::fromRange('LastWeek', self::TODAY);
	}

	/**
	 * @return array<string, array{string, ?int}>
	 */
	public static function provideDates(): array
	{
		return [
			'the first day' => ['1970-01-01', 0],
			'the second day' => ['1970-01-02', 1],
			'the day before the first' => ['1969-12-31', -1],
			'the reference day of the suite' => ['2026-09-29', 20725],
			'a leap day' => ['2024-02-29', 19782],
			'the day after a leap day' => ['2024-03-01', 19783],
			'the last day of a year' => ['2025-12-31', 20453],
			'a day that no month has' => ['2026-02-30', null],
			'a leap day in a year that has none' => ['2025-02-29', null],
			'a month that does not exist' => ['2026-00-10', null],
			'no leading zeros' => ['2026-9-29', null],
			'a short year' => ['26-09-29', null],
			'slashes' => ['2026/09/29', null],
			'a time after the date' => ['2026-09-29T00:00:00', null],
			'spaces around' => [' 2026-09-29 ', null],
			'a word' => ['today', null],
			'empty' => ['', null],
		];
	}

	#[DataProvider('provideDates')]
	public function testDayOfReadsACalendarDate(string $date, ?int $day): void
	{
		$this->assertSame($day, TAnalyticsFilter::dayOf($date));
	}

	public function testDayOfDoesNotFollowTheTimeZoneOfTheProcess(): void
	{
		$zone = \date_default_timezone_get();
		try {
			foreach (['Pacific/Kiritimati', 'Pacific/Pago_Pago', 'UTC'] as $other) {
				\date_default_timezone_set($other);
				$this->assertSame(20725, TAnalyticsFilter::dayOf('2026-09-29'), $other);
				$this->assertSame('2026-09-29', TAnalyticsFilter::dateOf(20725), $other);
				$this->assertSame(20697, TAnalyticsFilter::fromRange('mtd', 20725)->getFrom(), $other);
			}
		} finally {
			\date_default_timezone_set($zone);
		}
	}

	public function testDateOfWritesADayAsADate(): void
	{
		$this->assertSame('1970-01-01', TAnalyticsFilter::dateOf(0));
		$this->assertSame('1969-12-31', TAnalyticsFilter::dateOf(-1));
		$this->assertSame('2026-09-29', TAnalyticsFilter::dateOf(20725));
		$this->assertSame('2024-02-29', TAnalyticsFilter::dateOf(19782));
		$this->assertSame('2026-01-01', TAnalyticsFilter::dateOf(20454));
	}

	public function testDateOfAndDayOfAreInverses(): void
	{
		$wrong = [];
		for ($day = 19700; $day <= 21200; $day++) {
			if (TAnalyticsFilter::dayOf(TAnalyticsFilter::dateOf($day)) !== $day) {
				$wrong[] = $day;
			}
		}
		$this->assertSame([], $wrong);
	}

	public function testThePreviousRangeHasTheSameLengthAndEndsTheDayBefore(): void
	{
		$filter = TAnalyticsFilter::fromRange('28d', self::TODAY, ['device' => 'mobile']);
		$previous = $filter->getPrevious();
		$this->assertNotSame($filter, $previous);
		$this->assertSame(20670, $previous->getFrom());
		$this->assertSame(20697, $previous->getTo());
		$this->assertSame(28, $previous->getLength());
		$this->assertSame(['device' => 'mobile'], $previous->getDimensions());
		// The filter itself is not changed.
		$this->assertSame(20698, $filter->getFrom());

		$day = (new TAnalyticsFilter(20725, 20725))->getPrevious();
		$this->assertSame(20724, $day->getFrom());
		$this->assertSame(20724, $day->getTo());

		$twice = $filter->getPrevious()->getPrevious();
		$this->assertSame(20642, $twice->getFrom());
		$this->assertSame(20669, $twice->getTo());
	}

	public function testThePreviousRangeOfTheLongestRangeIsAsLong(): void
	{
		$previous = (new TAnalyticsFilter(10000, 13659))->getPrevious();
		$this->assertSame(6340, $previous->getFrom());
		$this->assertSame(9999, $previous->getTo());
	}

	public function testWithReturnsAFilterOverTheSameDaysWithThatDimensionValue(): void
	{
		$filter = new TAnalyticsFilter(20719, 20725, ['device' => 'mobile']);
		$added = $filter->with('channel', 'Direct');
		$this->assertNotSame($filter, $added);
		$this->assertSame(20719, $added->getFrom());
		$this->assertSame(20725, $added->getTo());
		$this->assertSame(['device' => 'mobile', 'channel' => 'Direct'], $added->getDimensions());
		// The filter itself is not changed.
		$this->assertSame(['device' => 'mobile'], $filter->getDimensions());
	}

	public function testWithReplacesAValue(): void
	{
		$filter = new TAnalyticsFilter(1, 2, ['device' => 'mobile', 'channel' => 'Direct']);
		$this->assertSame(['channel' => 'Direct', 'device' => 'tablet'], $filter->with('device', 'tablet')->getDimensions());
	}

	public function testWithAnEmptyValueRemovesTheDimension(): void
	{
		$filter = new TAnalyticsFilter(1, 2, ['device' => 'mobile', 'channel' => 'Direct']);
		$this->assertSame(['channel' => 'Direct'], $filter->with('device', '')->getDimensions());
		$this->assertSame(['device' => 'mobile', 'channel' => 'Direct'], $filter->with('browser', '')->getDimensions());
	}

	public function testTheFactoriesReturnTheClassTheyAreCalledOn(): void
	{
		$filter = NamedAnalyticsFilter::fromRange('7d', self::TODAY, ['device' => 'mobile']);
		$this->assertInstanceOf(NamedAnalyticsFilter::class, $filter);
		$this->assertInstanceOf(NamedAnalyticsFilter::class, $filter->getPrevious());
		$this->assertInstanceOf(NamedAnalyticsFilter::class, $filter->with('os', 'iOS'));
		foreach (['today', 'yesterday', 'mtd', '2026-09-01', '2026-09-01..2026-09-02'] as $range) {
			$this->assertInstanceOf(NamedAnalyticsFilter::class, NamedAnalyticsFilter::fromRange($range, self::TODAY), $range);
		}
	}
}
