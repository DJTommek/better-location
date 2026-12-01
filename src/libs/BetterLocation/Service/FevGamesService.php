<?php declare(strict_types=1);

namespace App\BetterLocation\Service;

use App\Utils\Strict;

/**
 * FevGames was replaced by Global Resonator. Event IDs are the same on both websites, so old links are still supported
 * but event is loaded from the new website.
 */
final class FevGamesService extends AbstractService
{
	const int ID = 24;
	const string NAME = 'FevGames';

	const string LINK = 'https://fevgames.net';

	public function __construct(
		private readonly GlobalResonatorService $globalResonatorService,
	) {
	}

	#[\Override]
 public function validate(): bool
	{
		return (
			$this->url &&
			$this->url->getDomain(2) === 'fevgames.net' &&
			$this->url->getPath() === '/ifs/event/' &&
			Strict::isPositiveInt($this->url->getQueryParameter('e'))
		);
	}

	#[\Override]
 public function process(): void
	{
		$eventId = Strict::intval($this->url->getQueryParameter('e'));
		$this->globalResonatorService->setInput((string)GlobalResonatorService::getEventUrl($eventId));
		$this->globalResonatorService->process();
		$this->collection->add($this->globalResonatorService->getCollection());
	}
}
