<?php

namespace ScripturNumTests;

use ScripturNum\Bible;

/**
 * A partial translation (in the style of Spanish) whose names have accented letters, and whose abbreviations are the
 * first letters of words that are in common use ("Est" begins "está", "Hab" begins "había", "Mat" begins "Matías").
 *
 * Only the books needed for the tests have these names.  The English names remain for the others.
 */
abstract class TestAccentedBible extends Bible
{
	// These are re-declared so that this class doesn't share storage with the English Bible.
	protected static $BOOK_NAMES = [];

	protected static $COMMON_TERMS = [];

	protected static $CONJUNCTIONS = [
		"chapter" => "capitulo",
		"and"     => "y",
		"through" => "hasta"
	];

	protected static function prepareBookNames()
	{
		parent::prepareBookNames();

		// Zero-indexed: Exodus is 1, Joshua 5, 1 Kings 10, Esther 16, Habakkuk 34, Matthew 39, Luke 41, John 42, Jude 64.
		static::$BOOK_NAMES[1]  = ['Éxodo', 'Éx'];
		static::$BOOK_NAMES[5]  = ['Josué', 'Jos'];
		static::$BOOK_NAMES[10] = static::ordinals(1, ['Reyes']);
		static::$BOOK_NAMES[16] = ['Ester', 'Est'];
		static::$BOOK_NAMES[34] = ['Habacuc', 'Hab'];
		static::$BOOK_NAMES[39] = ['Mateo', 'Mat'];
		static::$BOOK_NAMES[41] = ['Lucas', 'Luc'];
		static::$BOOK_NAMES[42] = ['Juan', 'Jn'];
		static::$BOOK_NAMES[64] = ['Judas', 'Jud'];

		static::$COMMON_TERMS = [];
	}
}
