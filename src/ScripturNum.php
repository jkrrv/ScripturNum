<?php


namespace ScripturNum;

use InvalidArgumentException;
use TypeError;

/**
 * The ScripturNum class, which represents a single continuous passage.
 *
 * @property-read ?int $int
 * @property-read ?int $book
 * @property-read ?int $startCh
 * @property-read ?int $startV
 * @property-read ?int $endCh
 * @property-read ?int $endV
 */
class ScripturNum
{
	protected $int;
	protected $book;
	protected $startCh;
	protected $startV;
	protected $endCh;
	protected $endV;

	const BOOK_MASK = 4278190080;
	const START_MASK = 16773120;
	const END_MASK = 4095;

	/**
	 * For parseString(): never match a book name without chapters or verses after it.
	 */
	const BARE_BOOKS_NONE = 'none';

	/**
	 * For parseString(): match a book name on its own, unless the name is a common word (see Bible::getCommonTerms()).
	 */
	const BARE_BOOKS_UNCOMMON = 'uncommon';

	/**
	 * For parseString(): match any book name on its own, even if it is a common word.
	 */
	const BARE_BOOKS_ALL = 'all';

	/**
	 * For parseString(): text that is not a reference is skipped silently.  Suitable for prose.
	 */
	const UNREADABLE_IGNORE = 'ignore';

	/**
	 * For parseString(): text that is not a reference is reported as an exception.  Suitable for text that is known to be
	 * a list of references.
	 */
	const UNREADABLE_REPORT = 'report';

	protected static $bibleClass = Bible::class;

	/**
	 * ScripturNum constructor.
	 *
	 * @param int|string $intOrString ScripturNum int or a human-readable string.
	 *
	 * @throws ScripturNumException  Thrown if the provided int or string can't be understood.
	 */
	public function __construct($intOrString)
	{
		if (is_numeric($intOrString)) {
			$int = (int)$intOrString;
		} else {
			try {
				$int = self::stringToInt($intOrString);
			} catch (TypeError $e) {
				throw new ScripturNumException("Invalid value provided to ScripturNum constructor.");
			}
		}
		self::intToRefNums($int, $this->book, $this->startCh, $this->startV, $this->endCh, $this->endV);
		$this->int = $int;
	}

	/**
	 * @param $what
	 *
	 * @since 2.0.0
	 *
	 * @return int
	 */
	public function __get($what)
	{
		switch ($what) {
			case "int":
				return $this->getInt();

			case "book":
				return $this->book;

			case "startCh":
				return $this->startCh;

			case "startV":
				return $this->startV;

			case "endCh":
				return $this->endCh;

			case "endV":
				return $this->endV;
		}
		throw new \Error("The requested property ($what) does not exist.");
	}

    protected function startInt(): int
    {
        return ($this->int & (self::BOOK_MASK | self::START_MASK)) >> 12;
    }

    protected function endInt(): int
    {
        return ($this->int & self::BOOK_MASK) >> 12 | ($this->int & self::END_MASK);
    }


	protected static $stringSettings = [
		'abbrev' => [
			'space' => '',
			'cvsep' => '.',
			'range' => '-',
			'names' => 1,
			'plurl' => false
		],
		'long'   => [
			'space' => ' ',
			'cvsep' => ':',
			'range' => '-',
			'names' => 0,
			'plurl' => true
		],
	];


	/**
	 * Update string settings.
	 *
	 * @param       $key
	 * @param array $settings
	 *
	 * @return void
	 */
	public static function setStringSettings($key, array $settings)
	{
		if ( ! isset(static::$stringSettings[$key])) {
			static::$stringSettings[$key] = [];
		}

		foreach (reset(static::$stringSettings) as $k => $v) {
			if (isset($settings[$k])) {
				static::$stringSettings[$key][$k] = $settings[$k];
			}
		}
	}


	/**
	 * Get the ScripturNum integer.
	 *
	 * @return int The ScripturNum integer
	 */
	public function getInt(): int
	{
		return $this->int;
	}


	/**
	 * Generic toString.  Uses the long form.
	 *
	 * @return string
	 * @throws ScripturNumException
	 */
	public function __toString(): string
	{
		return $this->getLongString();
	}


	/**
	 * Get a human-readable abbreviation for the passage.  By default, these are meant for usage in short links.
	 *
	 * @return string An abbreviation
	 * @throws ScripturNumException
	 */
	public function getAbbrev(): string
	{
		return $this->toString('abbrev');
	}


	/**
	 * Get a human-readable name of the passage.  By default, these are meant for humans to read.
	 *
	 * @return string The name of the passage, as one might pronounce it.
	 * @throws ScripturNumException
	 */
	public function getLongString(): string
	{
		return $this->toString('long');
	}


	/**
	 * Get a string.  Publicly-accessible.
	 *
	 * @since 2.0.0
	 *
	 * @throws ScripturNumException
	 */
	public function toString($options = []): string
	{
		$s = $this->getStringWithSettings($options);
		if (isset($options['callback']) && is_callable($options['callback'])) {
			$s = call_user_func($options['callback'], $s, $this);
		}
		return $s;
	}

    /**
     * Parse and standardize string options.
     *
     * @param $options
     * @return array
     * @throws ScripturNumException
     *
     * @internal
     */
    public static function parseStringOptions($options): array
    {
        $settingKey = 'long';
        if (is_string($options)) {
            $settingKey = $options;
            $options = [];
        } else if (is_array($options) && isset($options['settings'])) {
            $settingKey = $options['settings'];
        }

        if ( ! isset(static::$stringSettings[$settingKey])) {
            throw new ScripturNumException('Invalid key for creating a string.');
        }

        if ( ! isset(static::$stringSettings[$settingKey]['space'])) {
            throw new ScripturNumException('Invalid space character.');
        }

        if ( ! isset(static::$stringSettings[$settingKey]['cvsep'])) {
            throw new ScripturNumException('Invalid chapter-verse separation character.');
        }

        if ( ! isset(static::$stringSettings[$settingKey]['range'])) {
            throw new ScripturNumException('Invalid range character.');
        }

        if ( ! isset(static::$stringSettings[$settingKey]['names']) ||
            ! is_numeric(static::$stringSettings[$settingKey]['names'])) {
            throw new ScripturNumException('Invalid name offset.');
        }

        if ( ! isset(static::$stringSettings[$settingKey]['plurl'])) {
            throw new ScripturNumException('Plurality is not defined.');
        }

        $options['space'] = $options['space'] ?? static::$stringSettings[$settingKey]['space'];
        $options['cvsep'] = $options['cvsep'] ?? static::$stringSettings[$settingKey]['cvsep'];
        $options['range'] = $options['range'] ?? static::$stringSettings[$settingKey]['range'];
        $options['names'] = isset($options['names']) ? intval($options['names']) : intval(static::$stringSettings[$settingKey]['names']);
        $options['plurl'] = isset($options['plurl']) ? !!$options['plurl'] : !!static::$stringSettings[$settingKey]['plurl'];

        return $options;
    }

	/**
	 * Returns a human-readable string with the settings defined in a given set of settings.
	 *
	 * @param string|array $options The setting set to use, or an array of options.
	 *
	 * @return string The human-intelligible string.
	 * @throws ScripturNumException  If a setting is invalid.
	 */
	protected function getStringWithSettings(&$options): string
	{
		$options = static::parseStringOptions($options);

		$s = $options['space'];
		$c = $options['cvsep'];
		$r = $options['range'];
		$n = $options['names'];
		$p = $options['plurl'];

		if (!isset($options['excludeBook']) || !$options['excludeBook']) {
			$b = static::getBookNames();

			if ($n > count($b[$this->book - 1])) {
				$n = count($b[$this->book - 1]) - 1;
			}

			$b = $b[$this->book - 1][$n];

			if ($this->startCh !== $this->endCh && $p) {
				$b = self::pluralizeBookName($b);
			}
		} else {
			$b = "";
			$s = "";
		}

		if ($this->isWholeBook()) {
			return $b;
		} elseif ($this->isWholeChapters()) {
			if ($this->startCh === $this->endCh) {
				return $b . $s . $this->startCh;
			}

			return $b . $s . $this->startCh . $r . $this->endCh;
		} else {
			$startC = $this->startCh;
			$endC = $this->endCh;
			if (isset($options['excludeCh']) && !!$options['excludeCh']) {
				$startC = "";
				$endC = "";
				$c = "";
			}

			if ($this->bookHasSingleChapter()) {
				if ($this->startV === $this->endV) {
					return $b . $s . $this->startV;
				}

				return $b . $s . $this->startV . $r . $this->endV;
			} elseif ($this->startCh === $this->endCh) {
				if ($this->startV === $this->endV) {
					return $b . $s . $startC . $c . $this->startV;
				}

				return $b . $s . $startC . $c . $this->startV . $r . $this->endV;
			}

			return $b . $s . $startC . $c . $this->startV . $r . $endC . $c . $this->endV;
		}
	}

    /**
     * Remove a passage from this passage, returning an array of ScripturNum objects that represent the difference.
     *
     * @see ScripturNumArray::remove()
     *
     * @param $passageToRemove
     * @return ScripturNumArray
     * @throws ScripturNumException
     */
    public function remove($passageToRemove): ScripturNumArray
    {
        // if no overlap at all, keep whole (condition 1)
        if (!$this->overlapsWith($passageToRemove)) {
            return new ScripturNumArray([$this]);
        }

        // if fully contained, do not keep (condition 2)
        if ($passageToRemove->contains($this)) {
            return new ScripturNumArray([]);
        }

        $return = new ScripturNumArray();

        // if sn starts before other starts, keep sn start to other start-1 (condition 3)
        if ($this->startInt() < $passageToRemove->startInt()) {
            $return[] = static::newFromInts(
                $this->book,
                $this->startCh,
                $this->startV,
                $passageToRemove->startCh,
                $passageToRemove->startV - 1
            );
        }

        // if sn ends after other ends, keep other end+1 to sn end (condition 4)
        if ($this->endInt() > $passageToRemove->endInt()) {
            $return[] = static::newFromInts(
                $this->book,
                $passageToRemove->endCh,
                $passageToRemove->endV + 1,
                $this->endCh,
                $this->endV
            );
        }

        return $return;
    }


	/**
	 * Returns true if the passage is an entire chapter.
	 *
	 * @return bool
	 */
	public function isWholeChapters(): bool
	{
		$v = Bible::getVerseCounts();

		return ($this->startV === 1 && $this->endV === $v[$this->book - 1][$this->endCh - 1]);
	}

	/**
	 * Returns a ScripturNum for the current range, expanded to the whole chapter.
	 *
	 * @since 2.0.0
	 *
	 * @return static
	 * @throws ScripturNumException
	 */
	public function getWholeChapters(): ScripturNum
	{
		if ($this->isWholeChapters()) {
			return $this;
		}

		$i = static::refNumsToInt($this->book, $this->startCh, null, $this->endCh, null);
		return new static($i);
	}

	/**
	 * Returns a ScripturNum for the chapter after the current highest chapter.
	 *
	 * @since 2.0.0
	 *
	 * @return static
	 * @throws ScripturNumException
	 */
	public function getNextChapter(): ScripturNum
	{
		$v = Bible::getVerseCounts();
		if (! isset($v[$this->book]) && $this->endCh === count($v[$this->book - 1])) {
			throw new ScripturNumException("There are no more chapters in the Bible.");
		}
		if (! isset($v[$this->book - 1][$this->endCh])) {
			$i = static::refNumsToInt($this->book + 1, 1, null, 1, null);
		} else {
			$ch = $this->endCh + 1;
			$i = static::refNumsToInt($this->book, $ch, null, $ch, null);
		}
		return new static($i);
	}

	/**
	 * Returns a ScripturNum for the chapter prior to the current lowest chapter.
	 *
	 * @since 2.0.0
	 *
	 * @return static
	 * @throws ScripturNumException
	 */
	public function getPrevChapter(): ScripturNum
	{
		if ($this->startCh === 1 && $this->book === 1) {
			throw new ScripturNumException("There are no more chapters in the Bible.");
		}
		$v = Bible::getVerseCounts();
		if ($this->startCh === 1) {
			$ch = count($v[$this->book - 2]);
			$i = static::refNumsToInt($this->book - 1, $ch, null, $ch, null);
		} else {
			$ch = $this->startCh - 1;
			$i = static::refNumsToInt($this->book, $ch, null, $ch, null);
		}
		return new static($i);
	}

/**
	 * Get a ScripturNum for the whole book of the Bible that this passage is in, or this one if already a whole book.
	 *
	 * @return ScripturNum
	 * @throws ScripturNumException
	 */
	public function getWholeBook(): ScripturNum
	{
		if ($this->isWholeBook()) {
			return $this;
		}

		$v = Bible::getVerseCounts();

		$i = static::refNumsToInt($this->book, 1, null, count($v[$this->book - 1]), null);
		return new static($i);
	}

	/**
	 * Returns true if the passage is a whole book.
	 *
	 * @return bool
	 */
	public function isWholeBook(): bool
	{
		$v = Bible::getVerseCounts();

		return ($this->startCh === 1
		        && $this->startV === 1
		        && $this->endCh === count($v[$this->book - 1])
		        && $this->endV === $v[$this->book - 1][$this->endCh - 1]);
	}


	/**
	 * Returns true if the passage is just a single verse.
	 *
	 * @since 2.0.0
	 *
	 * @return bool
	 */
	public function isSingleVerse(): bool
	{
		return ($this->startCh === $this->endCh
		        && $this->startV === $this->endV);
	}


	/**
	 * Returns true if the book only has one chapter (e.g. Jude)
	 *
	 * @return bool
	 */
	public function bookHasSingleChapter(): bool
	{
		return Bible::bookHasSingleChapter($this->book - 1);
	}


	/**
	 * @param $bookName
	 *
	 * @return int
	 * @throws ScripturNumException
	 */
	protected static function bookNameToBookNum($bookName): int
	{
		$books = static::getBookNames();
		foreach ($books as $book => $bookNames) {
			if (Bible::in_arrayi($bookName, $bookNames)) {
				return $book + 1;
			}
		}
		throw new ScripturNumException('Book name is invalid.');
	}

	/**
	 * @return string[][]
	 *
	 * @since 2.0.0
	 *
	 * @see Bible::getBookNames()
	 */
	protected static function getBookNames(): array
	{
		return call_user_func([static::$bibleClass, 'getBookNames']);
	}

	/**
	 * @return string[]
	 *
	 * @since 2.0.0
	 *
	 * @see Bible::getCommonTerms()
	 */
	protected static function getCommonTerms(): array
	{
		return call_user_func([static::$bibleClass, 'getCommonTerms']);
	}

	/**
	 * @return string[]
	 *
	 * @since 2.0.0
	 *
	 * @see Bible::getConjunctions()
	 */
	protected static function getConjunctions(): array
	{
		return call_user_func([static::$bibleClass, 'getConjunctions']);
	}

	/**
	 * @param string $bookNameSingular
	 *
	 * @return string
	 *
	 * @since 2.0.0
	 *
	 * @see Bible::pluralizeBookName()
	 */
	protected static function pluralizeBookName(string $bookNameSingular): string
	{
		return call_user_func([static::$bibleClass, 'pluralizeBookName'], $bookNameSingular);
	}

	/**
	 * @param string $bookStr
	 * @param ?int   $startCh
	 * @param ?int   $startV
	 * @param ?int   $endCh
	 * @param ?int   $endV
	 *
	 * @return ScripturNum
	 * @throws ScripturNumException
	 */
	public static function newFromParsed(string $bookStr,
		$startCh = null, $startV = 1,
		$endCh = null, $endV = null): ScripturNum
	{
		$book = self::bookNameToBookNum($bookStr);
		self::validateRefNums($book, $startCh, $startV, $endCh, $endV);
		$int  = self::refNumsToInt($book, $startCh, $startV, $endCh, $endV);
		$c    = static::class;

		return new $c($int);
	}


	/**
	 * @param int      $book The book of the Bible the range is within. 1-rel.
	 * @param int      $startCh The chapter of the start of the range. 1-rel.
	 * @param int|null $startV The verse of the start of the range.  1-rel. Defaults to 1.
	 * @param int|null $endCh The end chapter of the range.  If null or not provided, assumed to be the same as the
	 *     start chapter.
	 * @param int|null $endV The end verse of the range.  If null or not provided, assumed to be the end of the
	 *     chapter.
	 *
	 * @return ScripturNum The ScripturNum object that represents this range of scripture.
	 *
	 * @throws ScripturNumException A chapter was requested that does not exist within the requested book.
	 * @throws ScripturNumException A verse was requested that does not exist within the requested range.
	 */
	public static function newFromInts(int $book,
		int $startCh, $startV = null,
        $endCh = null, $endV = null): ScripturNum
	{
		self::validateRefNums($book, $startCh, $startV, $endCh, $endV);
		$int = self::refNumsToInt($book, $startCh, $startV, $endCh, $endV);
		$c   = static::class;

		return new $c($int);
	}


    /**
     * Either throws the exception, or--if an array was provided to collect them--adds it to the array.  If the
     * exception doesn't already know what text it couldn't read, it is told.
     *
     * @since 2.3.0
     *
     * @param ScripturNumException $e
     * @param bool|array|null      $exceptions If an array, the exception is appended to it.  Otherwise, it is thrown.
     * @param string|null          $input      The text that couldn't be read.
     *
     * @return void
     * @throws ScripturNumException
     */
    protected static function report(ScripturNumException $e, &$exceptions, $input = null)
    {
        if ($e->getInput() === null && $input !== null) {
            $e->setInput($input);
        }
        if (is_array($exceptions)) {
            $exceptions[] = $e;
            return;
        }
        throw $e;
    }


	/**
	 * Takes a string that represents a single passage and returns it as an int.
	 *
	 * @param string $string A human-readable scripture reference that should be converted to an int.
	 *
	 * @return int The int.
	 *
	 * @throws ScripturNumException
	 */
	public static function stringToInt(string $string): int
	{
		// Standardize dashes
		$string = str_replace(['&ndash;', '–'], '-', $string);

		// Remove duplicate spaces (Can't remove all spaces because spaces may occur in book names like Song of Songs
		$string = preg_replace("/\s\s+/", ' ', $string);

		// Remove spaces among the numerical parts.
		$string = preg_replace("/(\d+)\s*([-.:])\s*(\d+)/i", '$1$2$3', $string);

		// Look for right-most space or alpha char.  This should separate book name from numerical ref.
		$spaceIndex = self::endOfBookName($string, true);
		$book       = trim(substr($string, 0, $spaceIndex));
		$ref        = substr($string, $spaceIndex);

		// Parse numbers
		self::refNumStringToRefNums($ref, $startCh, $startV, $endCh, $endV);

		// Change book name to number
		$book = self::bookNameToBookNum($book);

		// Assemble and return the int
		self::singleChapterBookNumbersAreVerses($book, $startCh, $startV, $endCh, $endV);
		self::validateRefNums($book, $startCh, $startV, $endCh, $endV);
		return self::refNumsToInt($book, $startCh, $startV, $endCh, $endV);
	}

	/**
	 * Takes a reference string for a single book and returns a plurality of ints for corresponding passages.  This
	 * should only be passed values that are known to be references, not just any text.
	 *
	 * Replacement: use parseString() with every book name allowed and unreadable text reported:
	 *
	 *     $passages = ScripturNum::parseString($string, ScripturNum::BARE_BOOKS_ALL, ScripturNum::UNREADABLE_REPORT, $exceptions);
	 *
	 * The differences are that the replacement:
	 * - Returns a ScripturNumArray, not an array of ints.  Call getInt() on each passage to get the ints.
	 * - Puts the passages in the order of the Bible, and combines any that overlap or are adjacent (so "John 3:16, 17"
	 *   is one passage, not two), whereas this method keeps the passages in the order written.
	 * - Reads references to more than one book (e.g. "John 3:16; Romans 8"), which this method does not.
	 *
	 * Passing an array for $exceptions has the same effect in both.  Without one, the first exception is thrown.
	 *
	 * @param string     $string A human-readable scripture reference that should be converted to one or more ints.
	 * Allows for commas and semicolons.
	 * @param bool|array $exceptions Pass an array to this parameter, and it will be populated with any exceptions that
	 * occur.  By passing an array, this will not throw the exception, and by not throwing the exception, execution
	 * continues and you may be apprised of multiple errors that may exist.
	 *
	 * @return int[] The ints.
	 * @throws ScripturNumException
	 * @see self::parseString()
	 *
	 * @since 2.0.0
	 * @deprecated 2.3.0 Use parseString() instead; see above.  This will be removed in 3.0.0.
	 */
	public static function stringToInts(string $string, &$exceptions = false): array
	{
		return static::parseSpan($string, $exceptions);
	}

	/**
	 * Standardizes the punctuation and whitespace of reference text, so that conjunctions, "through", and the like are
	 * expressed as the separators that the parser understands.
	 *
	 * @since 2.3.0
	 *
	 * @param string $string
	 *
	 * @return string
	 */
	protected static function normalize(string $string): string
	{
		// standardize punctuation bits
		foreach (static::punctuationPatterns() as $p) {
			$normalized = preg_replace($p[0], $p[1], $string);
			if ($normalized !== null) { // null if the string isn't valid UTF-8.
				$string = $normalized;
			}
		}
		$string = str_replace('&', ',', $string); // after the HTML entities for dashes, so as not to break them up.

		// Remove duplicate spaces (Can't remove all spaces because spaces may occur in book names like Song of Songs
		return preg_replace("/\s\s+/", ' ', $string);
	}

	/**
	 * The words and symbols (the language's conjunctions, and the various dashes) that stand for separators, as regular
	 * expressions, and the kinds of space.  Words must stand alone, so "and" within "Sandy" is not a conjunction, and neither is "y" within the
	 * Spanish "Reyes", or next to a digit.  Anything that isn't a letter or digit is a break.  Case doesn't matter.
	 *
	 * @since 2.3.0
	 *
	 * @return string[][]  Each is [the regular expression, what it is replaced with by normalize(), what it is
	 *                     replaced with (before being padded to its original length) by maskPunctuation()].
	 */
	protected static function punctuationPatterns(): array
	{
		$cj = static::getConjunctions();
		$words = [
			[$cj['and'],     ',', ','],
			[$cj['through'], '-', '-'],
			[$cj['chapter'], '',  ' '],
			['&endash;',     '-', '-'],
			['&ndash;',      '-', '-'],
			["\u{2013}",     '-', '-'], // en dash
		];

		$patterns = [];
		foreach ($words as $w) {
			if ((string)$w[0] === '') {
				continue; // The language has no word for this.
			}
			$quoted = preg_quote($w[0], '/');
			$pattern = '/' . $quoted . '/iu';
			if (preg_match('/^[\p{L}\p{N}]/u', $w[0])) { // words (as opposed to symbols) need to stand alone
				$pattern = '/(?<![\p{L}\p{N}])' . $quoted . '(?![\p{L}\p{N}])/iu';
			}
			$patterns[] = [$pattern, $w[1], $w[2]];
		}

		// Spaces that aren't the ordinary space (such as a non-breaking space) are spaces.
		$patterns[] = ['/(?! )\p{Zs}/u', ' ', ' '];

		return $patterns;
	}

	/**
	 * Finds where the name of the book ends in a string that has a book name and then numbers: just after the right-most
	 * letter (or, if $orSpace, space).  A letter is any letter, including those with accents, as "Josué" ends with one.
	 *
	 * @since 2.3.2
	 *
	 * @param string $string
	 * @param bool   $orSpace
	 *
	 * @return int  An offset in bytes.
	 */
	protected static function endOfBookName(string $string, bool $orSpace): int
	{
		if (preg_match($orSpace ? '/.*([\p{L}\s])/u' : '/.*(\p{L})/u', $string, $m, PREG_OFFSET_CAPTURE) !== 1
			// Not valid UTF-8, so it is read as bytes.
			&& preg_match($orSpace ? '/.*([a-zA-Z\s])/' : '/.*([a-zA-Z])/', $string, $m, PREG_OFFSET_CAPTURE) !== 1) {
			return 1;
		}
		return (int)$m[1][1] + strlen($m[1][0]);
	}

	/**
	 * Parses a single span: one book's name, followed by any number of references within that book.
	 *
	 * @since 2.3.0
	 *
	 * @param string     $string     The span, e.g. "John 3:16, 18; 4:2"
	 * @param bool|array $exceptions Pass an array to have exceptions collected, rather than thrown.
	 *
	 * @return int[]
	 * @throws ScripturNumException
	 */
	protected static function parseSpan(string $string, &$exceptions = false): array
	{
		$original = trim($string);

		$string = static::normalize($string);

		// Look for right-most alpha char.  This should separate book name from numerical ref.
		$spaceIndex = self::endOfBookName($string, false); // Space index may not actually be a space.
		$book       = trim(substr($string, 0, $spaceIndex));
		$ref        = substr($string, $spaceIndex);

		// Change book name to number
		try {
			$book = self::bookNameToBookNum($book);
		} catch (ScripturNumException $e) {
			static::report($e, $exceptions, $original);
			return [];
		}

		$ints = [];

		// Remove all spaces from reference.
		$ref = preg_replace("/\s*/", '', $ref);

		// A reference of nothing but separators (e.g. "John;") is just a bare book name.
		if (trim($ref, ',;') === '') {
			$ref = '';
		}

		$levelsOfCommas = (2 * (strpos($ref, ';') > -1) + (strpos($ref, ',') > -1));
		foreach (explode(";", $ref) as $sA) {
			if ($levelsOfCommas > 1) {
				unset($startCh, $startV, $endCh, $endV);
			}
			foreach (explode(",", $sA) as $s) {
				$s = trim($s);
				if ($s === "" && $ref !== "") // empty items are ignored, unless there's nothing but a book name.
					continue;
				try {
					// Parse numbers
					self::refNumStringToRefNums($s, $startCh, $startV, $endCh, $endV, true);

					// Assemble and return the int
					self::singleChapterBookNumbersAreVerses($book, $startCh, $startV, $endCh, $endV);
					self::validateRefNums($book, $startCh, $startV, $endCh, $endV);
					$ints[] = self::refNumsToInt($book, $startCh, $startV, $endCh, $endV);

				} catch (ScripturNumException $e) {
					static::report($e, $exceptions, $original);
					continue;
				}
			}
		}

		return $ints;
	}

	/**
	 * In a book of only one chapter (Obadiah, Philemon, 2 John, 3 John, and Jude), a number that is written alone is a
	 * verse, and not the chapter.  So "Jude 1" is verse 1, as "Jude 5" is verse 5, and as "Jude 1:1" is.  This makes
	 * what getAbbrev() writes for the first verse (such as "Ob1") readable.  A book's whole is written as its name.
	 *
	 * This is for numbers that were read from a string.  (Numbers larger than 1 are made into verses by
	 * validateRefNums(), which is also used for numbers that weren't.)
	 *
	 * @since 2.3.1
	 *
	 * @param int  $book    The book number, starting from 1.
	 * @param ?int $startCh
	 * @param ?int $startV
	 * @param ?int $endCh
	 * @param ?int $endV
	 *
	 * @return void
	 */
	protected static function singleChapterBookNumbersAreVerses(int $book, &$startCh, &$startV, &$endCh, &$endV)
	{
		if ($startCh === null || $startV !== null || $endV !== null || !Bible::bookHasSingleChapter($book - 1)) {
			return;
		}

		$startV  = $startCh;
		$endV    = $endCh ?? $startCh;
		$startCh = 1;
		$endCh   = 1;
	}

	/**
	 * Validate that reference numbers can be matched to verses that exist.
	 *
	 * @since 2.0.0  Previously, this functionality was handled within the refNumsToInt function.
	 *
	 * @param int  $book
	 * @param ?int $startCh
	 * @param ?int $startV
	 * @param ?int $endCh
	 * @param ?int $endV
	 *
	 * @return void
	 * @throws ScripturNumException
	 */
	protected static function validateRefNums(int $book, &$startCh, &$startV, &$endCh, &$endV)
	{
		$book--;
		if ($startCh > count(Bible::getVerseCounts()[$book]) ||
            $endCh > count(Bible::getVerseCounts()[$book]
			)) { // invalid request OR request for a single-chapter book.
			if (Bible::bookHasSingleChapter($book) && $startV === null && $endV === null) { // single-chapter book.
				$startV  = $startCh;
				$endV    = $endCh;
				$startCh = 1;
				$endCh   = 1;
			} else {
				throw new ScripturNumException("A chapter was requested that does not exist within the requested book.");
			}
		}
		if ($startCh === null && $endCh === null) { // whole book
			$startCh = 1;
			$endCh   = count(Bible::getVerseCounts()[$book]);
		}
		if (($startV - 1) > Bible::getVerseCounts()[$book][$startCh - 1] || ($endV - 1) > Bible::getVerseCounts()[$book][$endCh - 1]) {
			throw new ScripturNumException("A verse was requested that does not exist within the requested chapter.");
		}
	}

	/**
	 * Take reference indexes and convert them to the ScripturNum int.  Assumes numbers are already validated by either
	 * safely existing or being validated against self::validateRefNums()
	 *
	 * @param int $book
	 * @param ?int $startCh
	 * @param ?int $startV
	 * @param ?int $endCh
	 * @param ?int $endV
	 *
	 * @return int
	 */
	protected static function refNumsToInt(int $book, $startCh, $startV, $endCh, $endV): int
	{
		$v = Bible::getVerseCounts();
		$book--;
		$int = ($book) << 24;
		if ($startCh === null && $endCh === null) { // whole book
			$startCh = 1;
			$endCh   = count($v[$book]);
		}
		if ($endCh === null) { // single chapter
			$endCh = $startCh;
		}
		if ($startCh !== null) $startCh--;
		if ($startV !== null) $startV--;
		if ($endCh !== null) $endCh--;
		if ($endV !== null) $endV--;
		if ($endV === null) {
			$endV = $v[$book][$endCh] - 1;
		}

		$ch = 0;
		while ($ch < ($startCh)) {
			$startV += $v[$book][$ch];
			$ch++;
		}
		$ch = 0;
		while ($ch < ($endCh)) {
			$endV += $v[$book][$ch];
			$ch++;
		}

		$int += ($startV << 12);
		$int += ($endV);

		return $int;
	}

	/**
	 * This function reads through a single ref string (e.g. 3:5-6:9) one character at a time to parse it into a known
	 * reference.
	 *
	 * @param string $string The string to parse.
	 * @param        $chapterStart
	 * @param        $verseStart
	 * @param        $chapterEnd
	 * @param        $verseEnd
	 * @param bool   $useHints If true, will consider the values provided to the chapter and verse parameters in
	 *     parsing the string.  Default false.
	 *
	 * @throws ScripturNumException
	 */
	protected static function refNumStringToRefNums(string $string, &$chapterStart = null, &$verseStart = null, &$chapterEnd = null, &$verseEnd = null, bool $useHints = false)
	{
		if (preg_match('/[a-zA-Z]/', $string)) {
			throw new ScripturNumException("Parse Ref only handles the numerical part of the reference.  Alphabetical characters are not permitted.");
		}

		$startNums     = [];
		$endNums       = [];
		$currentNumber = '';
		$beforeHyphen  = true;
		$useHints      = $useHints && !!$chapterEnd;

		// adding the extra character allows the last digit to actually get parsed.
		foreach (str_split($string . ' ') as $char) {
			if (is_numeric($char)) {
				// still finding the full number
				$currentNumber .= $char;
			} else {
				// End of number.  Int-ify and assign to appropriate half.
				$currentNumber = (int)$currentNumber;
				if ($currentNumber === 0) {
					continue;
				}
				if ($beforeHyphen) {
					$startNums[] = $currentNumber;
				} else {
					$endNums[] = $currentNumber;
				}
				$currentNumber = ''; // reset for next number.

				if ($char == '-') {
					$beforeHyphen = false;
				}
			}
		}

		$numInx = count($startNums) * 10 + count($endNums) + ($useHints ? 100 : 0);
		switch ($numInx) {
			case 0: // whole book
				$chapterStart = null;
				$chapterEnd = null;
				$verseStart = null;
				$verseEnd = null;
				break;
			case 10: // one full chapter
				$chapterStart = $startNums[0];
				$chapterEnd   = $chapterStart;
				break;
			case 110: // One verse, same chapter as previous (Probably?)
				if (!$verseStart && !$verseEnd) { // Previous indicator was chapters only.  This should be, too.
					$chapterStart = $startNums[0];
					$chapterEnd = $chapterStart;
				} else { // Previous indicator had verses; this should be verses, too.
					$chapterStart = $chapterEnd;
					$verseStart   = $startNums[0];
					$verseEnd     = $verseStart;
				}
				break;
			case 11: // multiple full chapters
				$chapterStart = $startNums[0];
				$chapterEnd   = $endNums[0];
				break;
			case 111: // multiple verses from previous chapter (probably?)
				if (!$verseStart && !$verseEnd) { // Previous indicator was chapters only.  This should be, too.
					$chapterStart = $startNums[0];
					$chapterEnd = $endNums[0];
					$verseStart = null;
					$verseEnd = null;
				} else { // Previous indicator had verses; this should be verses, too.
					$chapterStart = $chapterEnd;
					$verseStart   = $startNums[0];
					$verseEnd     = $endNums[0];
				}
				break;
			case 12: // full chapter to part of chapter
			case 112:
				$chapterStart = $startNums[0];
				$verseStart   = null;
				$chapterEnd   = $endNums[0];
				$verseEnd     = $endNums[1];
				break;
			case 20: // one verse.  This is the weird case.
			case 120:
				$chapterStart = $startNums[0];
				$verseStart   = $startNums[1];
				$chapterEnd   = $chapterStart;
				$verseEnd     = $verseStart;
				break;
			case 21: // multiple verses from one chapter.
			case 121:
				$chapterStart = $startNums[0];
				$chapterEnd   = $chapterStart;
				$verseStart   = $startNums[1];
				$verseEnd     = $endNums[0];
				break;
			case 22: // multiple verses from across chapters
			case 122:
				$chapterStart = $startNums[0];
				$verseStart   = $startNums[1];
				$chapterEnd   = $endNums[0];
				$verseEnd     = $endNums[1];
				break;
			default:
				throw new ScripturNumException("Badly formed numerical reference.");
		}
	}

	/**
	 * Converts a ScripturNum int into reference numbers.
	 *
	 * @param int $int The ScripturNum integer
	 * @param int $book The book number
	 * @param int $chapterStart The first Chapter
	 * @param int $verseStart The first Verse
	 * @param int $chapterEnd The last Chapter
	 * @param int $verseEnd The last Verse
	 *
	 * @throws ScripturNumException If the reference is unintelligible.
	 */
	protected static function intToRefNums(int $int, &$book, &$chapterStart, &$verseStart, &$chapterEnd, &$verseEnd)
	{
		$book = $int >> 24;
		$int  -= ($book << 24);

		$refAIndex = $int >> 12;
		$int       -= ($refAIndex << 12);

		$refBIndex = &$int;

		if ($refBIndex < $refAIndex) {
			throw new ScripturNumException('Unintelligible Reference');
		}

		self::bkIndexToSingleRef($book, $refAIndex, $chapterStart, $verseStart);
		self::bkIndexToSingleRef($book, $refBIndex, $chapterEnd, $verseEnd);

		$book++;
	}


	/**
	 * Convert a ScrupturNum int into a concatenated number.  (Concatenated numbers are often used for text libraries.)
	 *
	 * @param int        $int The int representing the full passage
	 * @param string|int $concatStart The concatenated "number" possibly larger than an int representing the start of
	 *     the passage.
	 * @param string|int $concatEnd The concatenated "number" possibly larger than an int representing the end of the
	 *     passage.
	 *
	 * @throws ScripturNumException If the reference is unintelligible.
	 */
	public static function intToConcats(int $int, &$concatStart, &$concatEnd)
	{
		$p = [0, 0, 0, 0, 0];
		self::intToRefNums($int, $p[0], $p[1], $p[2], $p[3], $p[4]);
		$concatStart = $p[2] + ($p[1] * 1000) + ($p[0] * 1000000);
		$concatEnd   = $p[4] + ($p[3] * 1000) + ($p[0] * 1000000);
	}

	/**
	 * Parse a book index number into a chapter and verse.
	 *
	 * @param int $book Book number
	 * @param int $index Verse Index Number
	 * @param int $chapter Chapter
	 * @param int $verse Verse
	 *
	 * @throws ScripturNumException
	 */
	protected static function bkIndexToSingleRef($book, $index, &$chapter, &$verse)
	{
		$index++;
		$v       = Bible::getVerseCounts();
		$chapter = 0;
		if ( ! isset($v[$book])) {
			throw new ScripturNumException("There are not that many books in the Bible.");
		}
		while ($index > $v[$book][$chapter]) {
			$index -= $v[$book][$chapter];
			if ( ! isset($v[$book][++$chapter])) {
				throw new ScripturNumException("There are not that many verses in this book.");
			}
		}
		$chapter++;
		$verse = $index;
	}

	/**
	 * Given a string with any kind of text content, this method will search for any human-readable scripture references
	 * and try to parse them into discrete passages.  Returns a ScripturNumArray.
	 *
	 * Replacement: use parseString(), which returns the same thing and takes the same $exceptions.  The
	 * $excludeAllBookOnlyRefs flag becomes the $bareBookNames option:
	 *
	 *     // extractFromString($string, false, $exceptions) is the same as:
	 *     ScripturNum::parseString($string, ScripturNum::BARE_BOOKS_UNCOMMON, ScripturNum::UNREADABLE_IGNORE, $exceptions);
	 *
	 *     // extractFromString($string, true, $exceptions) is the same as:
	 *     ScripturNum::parseString($string, ScripturNum::BARE_BOOKS_NONE, ScripturNum::UNREADABLE_IGNORE, $exceptions);
	 *
	 * The options in the first example are the defaults, so if $exceptions isn't needed, it is simply `parseString($string)`.
	 *
	 * @param string $string
	 * @param bool $excludeAllBookOnlyRefs
	 * @param null $exceptions  To have exceptions collected rather than thrown, pass an array to this parameter.
	 *
	 * @return ScripturNumArray
	 * @throws ScripturNumException
	 * @since 2.0.0
	 * @deprecated 2.3.0 Use parseString() instead; see above.  This will be removed in 3.0.0.
	 *
	 * @see self::parseString()
	 */
	public static function extractFromString(string $string, bool $excludeAllBookOnlyRefs = false, &$exceptions = null): ScripturNumArray
	{
		return static::parseString(
			$string,
			$excludeAllBookOnlyRefs ? self::BARE_BOOKS_NONE : self::BARE_BOOKS_UNCOMMON,
			self::UNREADABLE_IGNORE,
			$exceptions);
	}

	/**
	 * Finds and parses the scripture references in a string.  The string may be prose with references in it, or text
	 * that is known to be a list of references, such as what a person types into a "scripture" field.  The options say
	 * which of these to expect.
	 *
	 * Prose (the defaults): references are found wherever they appear, and everything else is skipped.
	 *
	 *     ScripturNum::parseString('Read John 3:16 and Romans 8 today.');   // John 3:16, Romans 8
	 *
	 * A list of references: every reference that can be read is returned, and every item that can't is reported with
	 * its text, so that a person can be told what wasn't understood.  Book names are always allowed on their own, since
	 * there's no prose to protect.  Each item that can't be read is reported separately.
	 *
	 *     $exceptions = [];
	 *     $passages = ScripturNum::parseString('Romans 8; Hezekiah 1; Acts 2:38',
	 *                                          ScripturNum::BARE_BOOKS_ALL,
	 *                                          ScripturNum::UNREADABLE_REPORT,
	 *                                          $exceptions);
	 *     // $passages has Acts 2:38 and Romans 8.  $exceptions has one exception, and $exceptions[0]->getInput() is
	 *     // "Hezekiah 1".
	 *
	 * Items can be separated by semicolons, commas, line breaks, and the language's conjunction for "and".  A separator
	 * followed by chapters or verses continues the same book ("John 3:16; 4:2" is John 3:16 and John 4:2), and one
	 * followed by a book name starts a new passage.  Empty items are ignored.
	 *
	 * A chapter and a verse can be separated by either ":" or "." ("John 3:16" and "John 3.16" are the same), so that
	 * the short form that getAbbrev() writes ("Jn3.16") can be read.  In a book of one chapter, a number that is alone is
	 * a verse ("Jude 5", and "Ob1" for Obadiah 1:1).
	 *
	 * Book names, common terms and conjunctions are those of the class that this is called on, so a class with another
	 * language's Bible reads that language.
	 *
	 * The passages are returned in a ScripturNumArray, which puts them in the order of the Bible and combines any that
	 * overlap or are adjacent.  Each is an instance of the class this was called on.
	 *
	 * References that are found but are not valid (e.g. John 3:99) are always reported, whatever $unreadableText is.
	 *
	 * @since 2.3.0
	 *
	 * @param string     $string         The text to read.
	 * @param string     $bareBookNames  Whether a book name with nothing after it counts as a reference to the whole
	 *                                   book.  One of:
	 *                                   - BARE_BOOKS_NONE: never.  "John 3" is found, but "John" is not.
	 *                                   - BARE_BOOKS_UNCOMMON: only if the name isn't a common word, as listed by
	 *                                     Bible::getCommonTerms().  "Genesis" is found, but "Mark" and "Job" are not,
	 *                                     which keeps "mark my words" from being read as the book of Mark.  This is the
	 *                                     default.
	 *                                   - BARE_BOOKS_ALL: always, even for common words.
	 *                                   A name that is part of a longer reference ("John 3:16") is not also returned
	 *                                   as the whole book.
	 * @param string     $unreadableText What to do with text that isn't a reference.  One of:
	 *                                   - UNREADABLE_IGNORE: skip it.  This is the default.
	 *                                   - UNREADABLE_REPORT: report it as an exception, with the text available from
	 *                                     the exception's getInput().  Each item (text between semicolons, commas,
	 *                                     ampersands, line breaks and conjunctions) is reported separately.  Separators
	 *                                     and conjunctions don't count as text.
	 * @param bool|array $exceptions     To have exceptions collected rather than thrown, pass an array.  Otherwise, the
	 *                                   first exception is thrown.
	 *
	 * @return ScripturNumArray
	 * @throws ScripturNumException  If an exception occurs and $exceptions isn't an array.
	 * @throws InvalidArgumentException  If $bareBookNames or $unreadableText isn't one of the constants.
	 *
	 * @see ScripturNumException::getInput()
	 */
	public static function parseString(string $string,
	                                   string $bareBookNames = self::BARE_BOOKS_UNCOMMON,
	                                   string $unreadableText = self::UNREADABLE_IGNORE,
	                                   &$exceptions = null): ScripturNumArray
	{
		if (!in_array($bareBookNames, [self::BARE_BOOKS_NONE, self::BARE_BOOKS_UNCOMMON, self::BARE_BOOKS_ALL], true)) {
			throw new InvalidArgumentException("Invalid value for \$bareBookNames: $bareBookNames");
		}
		if (!in_array($unreadableText, [self::UNREADABLE_IGNORE, self::UNREADABLE_REPORT], true)) {
			throw new InvalidArgumentException("Invalid value for \$unreadableText: $unreadableText");
		}

		$results = new ScripturNumArray();
		$masked = static::maskPunctuation($string);
		$reportGaps = $unreadableText === self::UNREADABLE_REPORT;

		$pos = 0;
		foreach (static::scan($masked, $bareBookNames) as $m) {
			$start = $m[1];
			$end = $start + strlen($m[0]);

			if ($reportGaps) {
				foreach (static::unreadableItems($string, $masked, $pos, $start) as $item) {
					static::report(new ScripturNumException("Text is not a scripture reference.", 0, null, $item), $exceptions);
				}
			}

			foreach (static::parseSpan(substr($string, $start, $end - $start), $exceptions) as $i) {
				$results[] = new static($i);
			}
			$pos = max($pos, $end);
		}

		if ($reportGaps) {
			foreach (static::unreadableItems($string, $masked, $pos, strlen($string)) as $item) {
				static::report(new ScripturNumException("Text is not a scripture reference.", 0, null, $item), $exceptions);
			}
		}

		return $results;
	}

	/**
	 * Replaces conjunctions, dashes, and the like with the separator they stand for, so that they can be recognized when
	 * scanning.  The length in bytes is preserved, so that offsets in the result are also offsets in the original.
	 *
	 * @since 2.3.0
	 *
	 * @param string $string
	 *
	 * @return string
	 */
	protected static function maskPunctuation(string $string): string
	{
		foreach (static::punctuationPatterns() as $p) {
			$sep = $p[2];
			$masked = preg_replace_callback($p[0], function ($m) use ($sep) {
				return str_pad($sep, strlen($m[0]), ' ');
			}, $string);
			if ($masked !== null) { // null if the string isn't valid UTF-8.
				$string = $masked;
			}
		}

		return $string;
	}

	/**
	 * Finds the spans of a string that look like references.  Either a ":" or a "." can be between a chapter and a
	 * verse, so that what getAbbrev() writes ("Jn3.16") is found.  (A "." counts only if a digit follows it right away,
	 * so that the period that ends a sentence about "Psalm 23." is not a separator.)
	 *
	 * @since 2.3.0
	 *
	 * @param string $masked        The string, as processed by maskPunctuation().
	 * @param string $bareBookNames One of the BARE_BOOKS_* constants.
	 *
	 * @return array[]  Each is [the matched text, its offset], in the order found.  Matches that overlap an earlier one
	 *                  are left out.
	 */
	protected static function scan(string $masked, string $bareBookNames): array
	{
		$allBookNames = array_merge(...static::getBookNames());

		switch ($bareBookNames) {
			case self::BARE_BOOKS_NONE:
				$sets = [[$allBookNames, '+']];
				break;

			case self::BARE_BOOKS_ALL:
				$sets = [[$allBookNames, '*']];
				break;

			default: // BARE_BOOKS_UNCOMMON
				$common = static::getCommonTerms();
				$sets = [
					[array_diff($allBookNames, $common), '*'],
					[$common, '+']
				];
		}

		// A number that begins the name of a numbered book (as the 1 in "John 3:16 and 1 Kings 1" does) belongs to that book,
		// and not to the reference before it.
		$ordinalBooks = '';
		$ordinals = array_filter($allBookNames, function ($n) {
			return preg_match('/^\d/', $n) === 1;
		});
		if (count($ordinals) > 0) {
			$ordinalBooks = '(?!(?:' . implode('|', array_map(function ($n) {
				return preg_quote($n, '/');
			}, $ordinals)) . ')\b)';
		}

		$matches = [];
		foreach ($sets as $set) {
			if (count($set[0]) === 0) {
				continue;
			}
			$b = implode("|", array_map(function ($n) {
				return preg_quote($n, '/');
			}, $set[0]));
			$pattern = "\\b(?:$b)\\.?(?:[-\\s,;&]*{$ordinalBooks}1?\\d{1,2}(?:\\.(?=\\d)|:)?(?:1?\\d{1,2})?){$set[1]}\\b";
			$found = [];
			if (preg_match_all("/$pattern/iu", $masked, $found, PREG_OFFSET_CAPTURE) === false) {
				$found = [];
				preg_match_all("/$pattern/i", $masked, $found, PREG_OFFSET_CAPTURE);
			}
			$matches = array_merge($matches, $found[0] ?? []);
		}

		usort($matches, function ($a, $b) {
			return $a[1] - $b[1];
		});

		$ret = [];
		$lastStart = -1;
		$lastEnd = -1;
		foreach ($matches as $m) {
			if ($m[1] !== $lastStart && $m[1] < $lastEnd) {
				continue; // Overlapping match.
			}
			$ret[] = $m;
			$lastStart = $m[1];
			$lastEnd = $m[1] + strlen($m[0]);
		}
		return $ret;
	}

	/**
	 * Gets the items in part of the original string that are neither references nor mere separators.  Items are
	 * separated by semicolons, commas, ampersands, line breaks, and conjunctions.
	 *
	 * @since 2.3.0
	 *
	 * @param string $original
	 * @param string $masked   The string, as processed by maskPunctuation().
	 * @param int    $from     Offset of the start of the part to check.
	 * @param int    $to       Offset of the end of the part to check.
	 *
	 * @return string[]  The original text of each item, without surrounding separators.  Empty if there is nothing
	 *                   but separators.
	 */
	protected static function unreadableItems(string $original, string $masked, int $from, int $to): array
	{
		if ($to <= $from) {
			return [];
		}

		$items = [];
		$pieces = preg_split('/[;,&\r\n]+/', substr($masked, $from, $to - $from), -1, PREG_SPLIT_OFFSET_CAPTURE);
		foreach ($pieces as $piece) {
			if (!preg_match('/[^\s.:-]/', $piece[0], $first, PREG_OFFSET_CAPTURE)) {
				continue; // Nothing but separators.
			}
			$last = strlen(preg_replace('/[\s.:-]+\z/', '', $piece[0])); // The same characters as were looked for above.
			$items[] = substr($original, $from + $piece[1] + $first[0][1], $last - $first[0][1]);
		}
		return $items;
	}

	/**
	 * Test whether a given passage is within a given larger passage.  Will also return true if they are the same.
	 *
	 * @since 2.0.0
	 *
	 * @param int $largerPassage
	 *
	 * @return bool
	 */
	public function isWithinInt(int $largerPassage): bool
	{
		if (($this->int & self::BOOK_MASK) != ($largerPassage & self::BOOK_MASK))
			return false;

		if (($this->int & self::START_MASK) < ($largerPassage & self::START_MASK))
			return false;

		if (($this->int & self::END_MASK) > ($largerPassage & self::END_MASK))
			return false;

		return true;
	}

	/**
	 * Test whether a given passage is within a given larger passage.  Will also return true if they are the same.
	 *
	 * @since 2.0.0
	 *
	 * @param ScripturNum $largerPassage
	 *
	 * @return bool
	 */
	public function isWithin(ScripturNum $largerPassage): bool
	{
		return $this->isWithinInt($largerPassage->getInt());
	}

	/**
	 * Test whether a given passage has any commonality with another passage.
	 *
	 * @since 2.0.0
	 *
	 * @param int $otherPassage
	 *
	 * @return bool
	 */
	public function overlapsWithInt(int $otherPassage): bool
	{
		if (($this->int & self::BOOK_MASK) != ($otherPassage & self::BOOK_MASK))
			return false;

		if (($this->int & self::START_MASK) > (($otherPassage & self::END_MASK) << 12))
			return false;

		if (($this->int & self::END_MASK) < (($otherPassage & self::START_MASK) >> 12))
			return false;

		return true;
	}

	/**
	 * Test whether a given passage has any commonality with another passage.
	 *
	 * @since 2.0.0
	 *
	 * @param ScripturNum $otherPassage
	 *
	 * @return bool
	 */
	public function overlapsWith(ScripturNum $otherPassage): bool
	{
		return $this->overlapsWithInt($otherPassage->getInt());
	}

	/**
	 * Test whether a given passage has any commonality with another passage, or is adjacent to it.
	 *
	 * @since 2.0.0
	 *
	 * @param int $otherPassage
	 *
	 * @return bool
	 */
	public function overlapsOrAdjacentInt(int $otherPassage): bool
	{
		if (($this->int & self::BOOK_MASK) != ($otherPassage & self::BOOK_MASK))
			return false;

		if (($this->int & self::START_MASK) - (1 << 12) > (($otherPassage & self::END_MASK) << 12))
			return false;

		if ((($this->int & self::END_MASK) + 1) < (($otherPassage & self::START_MASK) >> 12))
			return false;

		return true;
	}

	/**
	 * Test whether a given passage has any commonality with another passage, or is adjacent to it.
	 *
	 * @since 2.0.0
	 *
	 * @param ScripturNum $otherPassage
	 *
	 * @return bool
	 */
	public function overlapsOrAdjacent(ScripturNum $otherPassage): bool
	{
		return $this->overlapsOrAdjacentInt($otherPassage->getInt());
	}

	/**
	 * Combines two adjacent or overlapping passages into one int.
	 *
	 * @since 2.0.0
	 *
	 * @param int $otherPassage
	 *
	 * @return int
	 * @throws ScripturNumException
	 *@since 2.0.0
	 */
	public function combineWithInt(int $otherPassage): int
	{
		if (!$this->overlapsOrAdjacentInt($otherPassage)) {
			throw new ScripturNumException("Cannot combine passages that aren't overlapping or adjacent.");
		}

		$newInt = $this->int & self::BOOK_MASK;
		$newInt += min($this->int & self::START_MASK, $otherPassage & self::START_MASK);
		$newInt += max($this->int & self::END_MASK, $otherPassage & self::END_MASK);

		return $newInt;
	}

	/**
	 * Combines two adjacent or overlapping passages into one ScripturNum.
	 *
	 * @since 2.0.0
	 *
	 * @param ScripturNum $otherPassage
	 *
	 * @return ScripturNum
	 * @throws ScripturNumException
	 */
	public function combineWith(ScripturNum $otherPassage): ScripturNum
	{
		$int = $this->combineWithInt($otherPassage->getInt());
		return new static($int);
	}

	/**
	 * Test whether a given passage contains a given smaller passage.  Will also return true if they are the same.
	 *
	 * @param int $smallerPassage
	 *
	 * @return bool
	 */
	public function containsInt(int $smallerPassage): bool
	{
		if (($this->int & self::BOOK_MASK) != ($smallerPassage & self::BOOK_MASK))
			return false;

		if (($this->int & self::START_MASK) > ($smallerPassage & self::START_MASK))
			return false;

		if (($this->int & self::END_MASK) < ($smallerPassage & self::END_MASK))
			return false;

		return true;
	}

	/**
	 * Test whether a given passage contains a given smaller passage.  Will also return true if they are the same.
	 *
	 * @param ScripturNum $smallerPassage
	 *
	 * @return bool
	 */
	public function contains(ScripturNum $smallerPassage): bool
	{
		return $this->containsInt($smallerPassage->getInt());
	}

	/**
	 * Generate a query statement that can be used to search an int column in generic SQL for a passage that is
	 * entirely contained within the given ScripturNum.
	 *
	 * @param string $columnRef  The name of the column or value to use in the query.
	 *
	 * @return string
	 */
	public function toSqlExclusive(string $columnRef): string
	{
		if ($this->isSingleVerse()) {
			$i = $this->getInt();
			return "$columnRef = $i";
		}

		$r = [];

		$mask = self::BOOK_MASK;
		$value = $this->int & self::BOOK_MASK;
		$r[] = "($columnRef & $mask) = $value";

		$mask = self::START_MASK;
		$value = ($this->int & self::START_MASK);
		$r[] = "($columnRef & $mask) >= $value";

		$mask = self::END_MASK;
		$value = ($this->int & self::END_MASK);
		$r[] = "($columnRef & $mask) <= $value";

		return "( " . implode(" AND ", $r) . " )";
	}

	/**
	 * Generate a query statement that can be used to search three numeric columns in generic SQL for a passage that is
	 * entirely contained within the given ScripturNum.  The three columns should represent book, start index, and end
	 * index respectively.
	 *
	 * @param string $bookColumnRef  The name of the column or value to use for the book index.
	 * @param string $startColumnRef The name of the column or value to use for the start index.
	 * @param string $endColumnRef   The name of the column or value to use for the end index.
	 *
	 * @return string
	 */
	public function toSqlExclusive3(string $bookColumnRef, string $startColumnRef, string $endColumnRef): string
	{
		$bookValue = $this->int >> 24;
		$startValue = ($this->int & self::START_MASK) >> 12;
		$endValue = ($this->int & self::END_MASK);

		if ($this->isSingleVerse()) {
			return "( $bookColumnRef = $bookValue AND $startColumnRef = $startValue AND $endColumnRef = $endValue )";
		}

		$r = [];
		$r[] = "$bookColumnRef = $bookValue";
		$r[] = "$startColumnRef >= $startValue";
		$r[] = "$endColumnRef <= $endValue";

		return "( " . implode(" AND ", $r) . " )";
	}

	/**
	 * Generate a query statement that can be used to search an int column in generic SQL for a passage that overlaps
	 * with the given ScripturNum.
	 *
	 * @param string $columnRef  The name of the column or value to use in the query.
	 *
	 * @return string
	 */
	public function toSqlInclusive(string $columnRef): string
	{
		$r = [];

		$mask = self::BOOK_MASK;
		$value = $this->int & self::BOOK_MASK;
		$r[] = "($columnRef & $mask) = $value";

		$mask = self::START_MASK;
		$value = ($this->int & self::END_MASK) << 12;
		$r[] = "($columnRef & $mask) <= $value";

		$mask = self::END_MASK;
		$value = ($this->int & self::START_MASK) >> 12;
		$r[] = "($columnRef & $mask) >= $value";

		return "( " . implode(" AND ", $r) . " )";
	}

	/**
	 * Generate a query statement that can be used to search three numeric columns in generic SQL for a passage that
	 * overlaps with the given ScripturNum.  The three columns should represent book, start index, and end index
	 * respectively.
	 *
	 * @param string $bookColumnRef  The name of the column or value to use for the book index.
	 * @param string $startColumnRef The name of the column or value to use for the start index.
	 * @param string $endColumnRef   The name of the column or value to use for the end index.
	 *
	 * @return string
	 */
	public function toSqlInclusive3(string $bookColumnRef, string $startColumnRef, string $endColumnRef): string
	{
		$bookValue = $this->int >> 24;
		$startValue = ($this->int & self::START_MASK) >> 12;
		$endValue = ($this->int & self::END_MASK);

		$r = [];
		$r[] = "$bookColumnRef = $bookValue";
		$r[] = "$startColumnRef <= $endValue";
		$r[] = "$endColumnRef >= $startValue";

		return "( " . implode(" AND ", $r) . " )";
	}


    /**
     * Get a ScripturNumArray representing the whole Bible.
     *
     * @return ScripturNumArray
     * @throws ScripturNumException -- would only be thrown if there's something peculiar with a custom Bible class.
     * @since 2.1.0
     */
    public static function getWholeBible(): ScripturNumArray
    {
        $sna = new ScripturNumArray();
        foreach (static::getBookNames() as $bookNames) {
            $sna[] = new static($bookNames[0]);
        }
        return $sna;
    }
}
