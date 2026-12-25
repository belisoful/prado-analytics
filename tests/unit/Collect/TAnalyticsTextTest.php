<?php

namespace belisoful\Analytics\Test\Unit\Collect;

use belisoful\Analytics\Collect\TAnalyticsText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TAnalyticsTextTest extends TestCase
{
	/**
	 * @return array<string, array{mixed, string}>
	 */
	public static function provideValues(): array
	{
		return [
			'text is kept' => ['Hello, world', 'Hello, world'],
			'an integer is its digits' => [42, '42'],
			'a negative integer' => [-7, '-7'],
			'a float is its text' => [1.5, '1.5'],
			'multibyte text is kept' => ['Zoë 日本語 🚀', 'Zoë 日本語 🚀'],
			'empty text' => ['', ''],
			'null is empty' => [null, ''],
			'true is empty' => [true, ''],
			'false is empty' => [false, ''],
			'an array is empty' => [['a'], ''],
			'an object is empty' => [new \stdClass(), ''],
			'invalid UTF-8 is empty' => ["abc\xC3\x28", ''],
			'a lone continuation byte is empty' => ["\x80", ''],
			'Latin-1 bytes are empty' => ["caf\xE9", ''],
			'a control character is a space' => ["a\x00b", 'a b'],
			'a run of control characters is one space' => ["a\x00\x01\x1F\x7Fb", 'a b'],
			'tab and line breaks are spaces' => ["a\tb\r\nc", 'a b c'],
			'two runs are two spaces' => ["a\nb\nc", 'a b c'],
			'only control characters is empty' => ["\x00\x1F\x7F", ''],
			'leading and trailing spaces are removed' => ['   hi there  ', 'hi there'],
			'leading and trailing control characters are removed' => ["\r\n hi \t\n", 'hi'],
			'inner spaces stay' => ['a  b', 'a  b'],
		];
	}

	#[DataProvider('provideValues')]
	public function testCleanPreparesAValue(mixed $value, string $expected): void
	{
		$this->assertSame($expected, TAnalyticsText::clean($value));
	}

	public function testCleanCutsAtTheDefaultLengthOf255Bytes(): void
	{
		$this->assertSame(\str_repeat('a', 255), TAnalyticsText::clean(\str_repeat('a', 300)));
		$this->assertSame(\str_repeat('a', 255), TAnalyticsText::clean(\str_repeat('a', 255)));
		$this->assertSame(\str_repeat('a', 254), TAnalyticsText::clean(\str_repeat('a', 254)));
	}

	public function testCleanCutsToTheGivenLength(): void
	{
		$this->assertSame('abcde', TAnalyticsText::clean('abcdefgh', 5));
		$this->assertSame('abcdefgh', TAnalyticsText::clean('abcdefgh', 8));
		$this->assertSame('12345', TAnalyticsText::clean(1234567, 5));
	}

	public function testCleanCutsAfterTheLastWholeCharacterThatFits(): void
	{
		// 'é' is two bytes, so five bytes hold two of them and no half.
		$this->assertSame('éé', TAnalyticsText::clean('ééé', 5));
		$this->assertSame('ééé', TAnalyticsText::clean('ééé', 6));
		// '日' is three bytes.
		$this->assertSame('a日', TAnalyticsText::clean('a日本', 6));
		// An emoji of four bytes does not fit in three.
		$this->assertSame('', TAnalyticsText::clean('🚀', 3));
		$this->assertSame('ab', TAnalyticsText::clean('ab🚀', 5));
	}

	public function testTheCutResultIsStillValidUtf8(): void
	{
		$text = \str_repeat('日本語', 100);
		for ($length = 1; $length <= 12; $length++) {
			$cut = TAnalyticsText::clean($text, $length);
			$this->assertSame(1, \preg_match('//u', $cut), 'length ' . $length);
			$this->assertSame(\intdiv($length, 3) * 3, \strlen($cut), 'length ' . $length);
		}
	}

	public function testACutThatEndsOnASpaceLeavesNoTrailingSpace(): void
	{
		$this->assertSame('abc', TAnalyticsText::clean('abc def', 4));
		$this->assertSame('abc', TAnalyticsText::clean("abc\n\ndef", 4));
	}

	public function testTheLengthCountsTheTextAfterItIsTrimmed(): void
	{
		$this->assertSame('abcd', TAnalyticsText::clean('    abcd    ', 4));
	}

	/**
	 * @return array<string, array{mixed, int, int, ?int}>
	 */
	public static function provideIntegers(): array
	{
		return [
			'an integer in the bounds' => [5, 0, 10, 5],
			'the least' => [0, 0, 10, 0],
			'the greatest' => [10, 0, 10, 10],
			'under the least is the least' => [-3, 0, 10, 0],
			'over the greatest is the greatest' => [11, 0, 10, 10],
			'numeric text' => ['42', 0, 100, 42],
			'numeric text with a space before it' => [' 7', 0, 100, 7],
			'negative numeric text' => ['-4', -10, 10, -4],
			'text with a fraction is rounded' => ['3.6', 0, 100, 4],
			'a half rounds away from zero' => ['2.5', 0, 100, 3],
			'a negative half rounds away from zero' => [-2.5, -10, 10, -3],
			'a float is rounded' => [3.4, 0, 100, 3],
			'a float over the greatest' => [1.0e30, 0, 100, 100],
			'a float under the least' => [-1.0e30, -5, 100, -5],
			'exponent text' => ['1e3', 0, 5000, 1000],
			'numeric text past an integer is the greatest' => ['99999999999999999999999', 0, 600000, 600000],
			'text that is no number' => ['abc', 0, 10, null],
			'text that begins with a number' => ['12px', 0, 100, null],
			'empty text' => ['', 0, 10, null],
			'hexadecimal text' => ['0x1A', 0, 100, null],
			'null' => [null, 0, 10, null],
			'true' => [true, 0, 10, null],
			'false' => [false, 0, 10, null],
			'an array' => [[1], 0, 10, null],
			'an object' => [new \stdClass(), 0, 10, null],
			'not a number' => [\NAN, 0, 10, null],
			'infinity' => [\INF, 0, 10, null],
			'negative infinity' => [-\INF, 0, 10, null],
			'text that overflows to infinity' => ['1e999', 0, 10, null],
		];
	}

	#[DataProvider('provideIntegers')]
	public function testIntegerReadsAWholeNumberHeldToTheBounds(mixed $value, int $min, int $max, ?int $expected): void
	{
		$this->assertSame($expected, TAnalyticsText::integer($value, $min, $max));
	}
}
