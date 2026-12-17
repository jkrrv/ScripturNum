<?php

namespace ScripturNumTests;

use PHPUnit\Framework\TestCase;
use ScripturNum\ScripturNum;
use ScripturNum\ScripturNumArray;

/**
 * A letter with an accent is a letter, as one without an accent is.  A book name that is only the beginning of a word
 * ("Mat" in "Matías") is not a reference, and one that is only the end of a word is not either.  See issue #25.
 *
 * Without the "u" flag, PCRE sees each byte of a letter such as "í" as a character that is not a letter, so that a word
 * boundary was found between "Mat" and "í".
 */
class ScripturNumAccentedLetterTests extends TestCase
{
	/**
	 * @return string[]
	 */
	protected static function strings(ScripturNumArray $a): array
	{
		$r = [];
		foreach ($a as $s) {
			$r[] = $s->getLongString();
		}
		return $r;
	}

	/**
	 * What parseString() finds, in each of the ways that it can be asked for bare book names.
	 *
	 * @return string[][]  Indexed by the BARE_BOOKS_* constant.
	 */
	protected static function parseAll(string $text, string $class = ScripturNum::class): array
	{
		$r = [];
		foreach ([ScripturNum::BARE_BOOKS_NONE, ScripturNum::BARE_BOOKS_UNCOMMON, ScripturNum::BARE_BOOKS_ALL] as $mode) {
			$r[$mode] = self::strings($class::parseString($text, $mode));
		}
		return $r;
	}

	/**
	 * Checks that the text is read in the same way in every mode.
	 *
	 * @param string[] $expected
	 */
	protected function assertFinds(array $expected, string $text, string $class = ScripturNum::class)
	{
		foreach (self::parseAll($text, $class) as $mode => $found) {
			$this->assertSame($expected, $found, "'$text' with '$mode'");
		}
	}

	// ---- After a name ----

	public function test_issue25_accentedLetterAfterAName()
	{
		$this->assertFinds([], 'Matías said hello'); // from the issue
		$this->assertFinds([], 'Matías 3');
		// The abbreviations "Est", "Hab", "Mat", "Luc" and "Jud" begin words that are common in Spanish.
		foreach (['está', 'estás', 'estándar', 'había', 'Matías', 'Lucía', 'Judío'] as $word) {
			$this->assertFinds([], "Hola $word, ¿qué tal?", TestAccentedScripturNum::class);
		}
	}

	public function test_issue25_anAccentIsTheSameAsAnyOtherLetter()
	{
		// Each pair is read in the same way, after a name, before one, and after a reference.
		$pairs = [['Matí', 'Matx'], ['éMat 3', 'xMat 3'], ['John 3:16é', 'John 3:16x'], ['éJohn 3:16', 'xJohn 3:16']];
		foreach ($pairs as $pair) {
			$this->assertSame(self::parseAll($pair[1]), self::parseAll($pair[0]), "'$pair[0]' and '$pair[1]'");
		}
	}

	public function test_issue25_aNumberedBookNameBeforeAnAccentedLetter()
	{
		// The number that begins the name of a book belongs to the book (see #23), and a number that doesn't belongs to the
		// reference before it.  "1 Reyesé" is not the name of a book, as "1 Reyesx" is not.
		$this->assertFinds(['1 Reyes 1', 'Juan 3:16'], 'Juan 3:16 y 1 Reyes 1', TestAccentedScripturNum::class);
		$this->assertSame(
			self::parseAll('Juan 3:16 y 1 Reyesx 1', TestAccentedScripturNum::class),
			self::parseAll('Juan 3:16 y 1 Reyesé 1', TestAccentedScripturNum::class));
	}

	// ---- Before a name ----

	public function test_issue25_accentedLetterBeforeAName()
	{
		$this->assertFinds([], 'éMat 3');
		$this->assertFinds([], 'ЖMat 3'); // another script
		$this->assertFinds([], 'ñÉxodo 3', TestAccentedScripturNum::class); // (this threw an exception)
	}

	// ---- Names with accents ----

	public function test_issue25_namesWithAccentedLetters()
	{
		// A name that begins with an accented letter was never found: there is no boundary before it.
		$this->assertFinds(['Éxodo 3:14'], 'Éx 3:14', TestAccentedScripturNum::class);
		$this->assertFinds(['Josué 1:9'], 'Lee Josué 1:9.', TestAccentedScripturNum::class);
		$this->assertFinds([], 'Éxodoé 3', TestAccentedScripturNum::class); // (this threw an exception)
	}

	public function test_issue25_namesWithAccentedLettersAreNotCaseSensitive()
	{
		// Without the "u" flag, "É" and "é" were not the same, as "E" and "e" are.
		$this->assertFinds(['Éxodo 3'], 'ÉXODO 3', TestAccentedScripturNum::class);
		$this->assertFinds(['Josué 1'], 'josué 1', TestAccentedScripturNum::class);
	}

	// ---- References are still found next to accented text ----

	public function test_issue25_referencesNextToAccentedWords()
	{
		$this->assertFinds(['John 3:16'], 'Mamá leyó (John 3:16), también');
		$this->assertFinds(['John 3:16'], '¿John 3:16? —está bien');
		$this->assertFinds(['Mateo 5:3', 'Juan 3:16'], 'María leyó Mateo 5:3 y Juan 3:16 hoy', TestAccentedScripturNum::class);
	}

	// ---- Where things are in the string ----

	public function test_issue25_listsReportTheAccentedWords()
	{
		// The offsets that the items are found at are in bytes, and each of these letters is two.
		$ex = [];
		$r = ScripturNum::parseString("áéíóúñ; Matías, John 3:16 and había", ScripturNum::BARE_BOOKS_ALL, ScripturNum::UNREADABLE_REPORT, $ex); // English, not Spanish.
		$this->assertSame(['John 3:16'], self::strings($r));
		$inputs = [];
		foreach ($ex as $e) {
			$inputs[] = $e->getInput();
		}
		$this->assertSame(['áéíóúñ', 'Matías', 'había'], $inputs);
	}

	// ---- Other ways to read ----

	public function test_issue25_textThatIsNotValidUtf8IsStillRead()
	{
		$text = "John 3:16 \xFF bien";
		$this->assertFalse(mb_check_encoding($text, 'UTF-8'));
		$this->assertFinds(['John 3:16'], $text);
	}

	public function test_issue25_extractFromString()
	{
		$this->assertSame([], self::strings(ScripturNum::extractFromString('Matías said hello')));
	}
}
