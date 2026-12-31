<?php declare(strict_types=1);

namespace App\BetterLocation\Service\Coordinates;

use App\BetterLocation\BetterLocationCollection;
use App\BetterLocation\Service\Exceptions\InvalidLocationException;
use App\Factory;
use App\Utils\StringUtils;
use Tracy\Debugger;
use Tracy\ILogger;

abstract class WGS84AbstractService extends AbstractService
{
	private const RE_HEMISPHERE = '[-+NSWE]';
	private const RE_OPTIONAL_HEMISPHERE = '(' . self::RE_HEMISPHERE . ')?';

	// A sign or hemisphere directly before a number or degree symbol starts the next pair.
	private const RE_OPTIONAL_TRAILING_HEMISPHERE = '(' . self::RE_HEMISPHERE . '(?![0-9°]))?';

	/**
	 * A hemisphere with spaces on both sides can still be ambiguous, e.g.
	 * N 52.1111 E 12.2222 S 53.1111 W 13.2222
	 */
	private const RE_BETWEEN_COORDS = '[;.,\\s]{1,3}';

	/**
	 * Must be used Unicode version instead of ° and regex has to contain modifier "u", eg: /someRegex/u
	 * @see https://stackoverflow.com/questions/7211541/having-trouble-with-a-preg-match-all-and-a-degree-symbol/20429497
	 */
//	private const RE_OPTIONAL_DEGREE_SIGN = '(?:\x{00B0})?';
	private const RE_OPTIONAL_DEGREE_SIGN = '°?';

	/**
	 * Strict less-buggy version
	 * N52.1111 E12.2222 S53.1111 W13.2222
	 */
//	private const RE_SPACE_BETWEEN_COORDS = ', ?';

	private const RE_OPTIONAL_SPACE = ' {0,4}';

	private const RE_OPTIONAL_SEMICOLON = ':?';

	abstract protected static function getReCoords(): string;

	/**
	 * Unify characters, that are commonly used in coordinates but are not directly supported by regex
	 */
	private static function normalizeInput(string $input): string
	{
		$input = StringUtils::translit($input); // Replace prime (′) and double prime (″) as single-quote and doublequote
		return str_replace('\'\'', '"', $input); // Replace two quotes as one doublequote
	}

	public static function getRegex(): string
	{
		return
			self::RE_OPTIONAL_HEMISPHERE .
			self::RE_OPTIONAL_SEMICOLON .
			self::RE_OPTIONAL_SPACE . self::RE_OPTIONAL_DEGREE_SIGN . self::RE_OPTIONAL_SPACE .
			static::getReCoords() .
			self::RE_OPTIONAL_SPACE . self::RE_OPTIONAL_DEGREE_SIGN . self::RE_OPTIONAL_SPACE .
			self::RE_OPTIONAL_HEMISPHERE .

			self::RE_BETWEEN_COORDS .

			self::RE_OPTIONAL_HEMISPHERE .
			self::RE_OPTIONAL_SEMICOLON .
			self::RE_OPTIONAL_SPACE . self::RE_OPTIONAL_DEGREE_SIGN . self::RE_OPTIONAL_SPACE .
			static::getReCoords() .
			self::RE_OPTIONAL_SPACE . self::RE_OPTIONAL_DEGREE_SIGN . self::RE_OPTIONAL_SPACE .
			self::RE_OPTIONAL_TRAILING_HEMISPHERE;
	}

	#[\Override]
 public function validate(): bool
	{
		$input = self::normalizeInput($this->input);
		if (preg_match('/^' . static::getRegex() . '$/iu', $input, $matches)) {
			$this->data->matches = $matches;
			return true;
		}
		return false;
	}


	#[\Override]
 public static function findInText(string $text): BetterLocationCollection
	{
		$collection = new BetterLocationCollection();
		$text = self::normalizeInput($text);
		if (preg_match_all('/' . self::getRegex() . '/iu', $text, $matches)) {
			for ($i = 0; $i < count($matches[0]); $i++) {
				$coordsRaw = $matches[0][$i];
				$service = Factory::getContainer()->get(static::class);
				$service->setInput($coordsRaw);
				try {
					if ($service->validate()) {
						$service->process();
						$collection->add($service->getCollection());
					} else {
						Debugger::log(sprintf('Coordinate input "%s" was findInText() but not validated', $coordsRaw), Debugger::ERROR);
					}
				} catch (InvalidLocationException $exception) {
					Debugger::log($exception, ILogger::DEBUG);
				}
			}
		}
		return $collection;
	}
}
