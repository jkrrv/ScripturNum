<?php

namespace ScripturNumTests;

use ScripturNum\ScripturNum;

/**
 * A ScripturNum that uses the partial translation, with accented letters, of TestAccentedBible.
 */
class TestAccentedScripturNum extends ScripturNum
{
	protected static $bibleClass = TestAccentedBible::class;
}
