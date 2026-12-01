<?php declare(strict_types=1);

namespace App\BetterLocation\Service;

use App\BetterLocation\BetterLocation;
use App\Config;
use App\Icons;
use App\Ingress\PortalProvider;
use App\Utils\Ingress;
use App\Utils\Requestor;
use App\Utils\Strict;
use App\Utils\Utils;
use DJTommek\Coordinates\CoordinatesInterface;
use Nette\Http\UrlImmutable;
use Tracy\Debugger;

/**
 * Ingress First Saturday (IngressFS) events, successor of FevGames.
 */
final class GlobalResonatorService extends AbstractService
{
	const int ID = 74;
	const string NAME = 'Global Resonator';

	const string LINK = 'https://globalresonator.com';

	public function __construct(
		private readonly PortalProvider $ingressClient,
		private readonly IngressIntelService $ingressIntelService,
		private readonly Requestor $requestor,
	) {
	}

	/**
	 * Canonical URL of the event, other variants are only redirecting to this one.
	 */
	public static function getEventUrl(int $eventId): UrlImmutable
	{
		return new UrlImmutable(self::LINK . '/ifs/event/?e=' . $eventId);
	}

	#[\Override]
	public function validate(): bool
	{
		return (
			$this->url &&
			$this->url->getDomain(2) === 'globalresonator.com' &&
			in_array(rtrim($this->url->getPath(), '/'), ['/event', '/ifs/event'], true) &&
			Strict::isPositiveInt($this->url->getQueryParameter('e'))
		);
	}

	#[\Override]
	public function process(): void
	{
		$eventUrl = self::getEventUrl(Strict::intval($this->url->getQueryParameter('e')));
		$body = $this->requestor->get($eventUrl, Config::CACHE_TTL_GLOBAL_RESONATOR);
		$finder = new \DOMXPath(Utils::domFromUTF8($body));

		$eventNameEl = $finder->query('//*[@id="fs-event-container"]//h2')->item(0);
		if ($eventNameEl === null) {
			return; // Event does not exist
		}
		// WordPress is replacing hyphens in event name with en dashes
		$eventName = str_replace(' – ', ' - ', trim($eventNameEl->textContent));

		[$basePortalLocation, $basePortalName] = $this->extractPortalData($finder, 'Base Portal:');
		[$restockPortalLocation, $restockPortalName] = $this->extractPortalData($finder, 'Restocking Portal:');

		$portalLocation = $basePortalLocation ?? $restockPortalLocation;
		if ($portalLocation === null) {
			return;
		}

		$location = new BetterLocation(
			$this->inputUrl,
			$portalLocation->getLat(),
			$portalLocation->getLon(),
			self::class,
		);
		$location->setPrefixMessage(sprintf('<a href="%s">%s</a>', $eventUrl, htmlspecialchars($eventName)));
		$this->injectPortalDataIntoEventLocation($location, $basePortalLocation, 'Base portal', $basePortalName ?? 'Unknown name', usePortalAddress: true);
		$this->injectPortalDataIntoEventLocation($location, $restockPortalLocation, 'Restock portal', $restockPortalName ?? 'Unknown name', usePortalAddress: false);
		$this->collection->add($location);
	}

	/**
	 * @return array{?BetterLocation, ?string} Portal location and name
	 */
	private function extractPortalData(\DOMXPath $finder, string $label): array
	{
		// Label must be direct text of the line, to not match event description or timeline
		$lineEl = $finder->query(sprintf(
			'//*[@id="fs-event-container"]//div[@class="fs-meta-line"][starts-with(normalize-space(text()[1]), "%s")]',
			$label,
		))->item(0);
		if ($lineEl === null) {
			return [null, null];
		}

		$portalName = trim($finder->query('./span[@class="info"]', $lineEl)->item(0)->textContent ?? '');
		$portalName = $portalName === '' ? null : $portalName;

		$intelLinkEl = $finder->query('./a[normalize-space()="Intel Link"]', $lineEl)->item(0);
		if (!$intelLinkEl instanceof \DOMElement) {
			return [null, $portalName];
		}

		$intelLink = $intelLinkEl->getAttribute('href');
		if (Strict::isUrl($intelLink) === false) {
			return [null, $portalName];
		}

		// Service is keeping coordinates from previous input, so use fresh instance for each portal
		$ingressIntelService = clone $this->ingressIntelService;
		$ingressIntelService->setInput($intelLink);
		if ($ingressIntelService->validate() === false) {
			return [null, $portalName];
		}
		$ingressIntelService->process();

		return [$ingressIntelService->getFirst(), $portalName];
	}

	private function injectPortalDataIntoEventLocation(
		BetterLocation $eventLocation,
		?CoordinatesInterface $portalLocation,
		string $descriptionPrefix,
		string $portalName,
		bool $usePortalAddress,
	): void {
		if ($portalLocation === null) {
			return;
		}

		try {
			$portal = $this->ingressClient->getPortalByCoords($portalLocation->getLat(), $portalLocation->getLon());
		} catch (\Throwable $exception) {
			Debugger::log($exception, Debugger::EXCEPTION);
			return;
		}

		// Unable to load portal data in API, fallback to simplified Intel link
		if ($portal === null) {
			$description = sprintf('<a href="%s">%s %s</a>',
				Ingress::generateIntelPortalLink($portalLocation->getLat(), $portalLocation->getLon()),
				htmlspecialchars($portalName),
				Icons::INGRESS_INTEL,
			);
		} else {
			$description = Ingress::generatePortalLinkMessage($portal);
		}

		$eventLocation->addDescription(
			sprintf('%s: %s', $descriptionPrefix, $description),
			(!$eventLocation->hasDescription(Ingress::BETTER_LOCATION_KEY_PORTAL) ? Ingress::BETTER_LOCATION_KEY_PORTAL : null),
		);

		if (
			$usePortalAddress
			&& $portal !== null
			&& ($portalAddress = Ingress::getPortalAddress($portal)) !== null
		) {
			$eventLocation->setAddress(htmlspecialchars($portalAddress));
		}
	}
}
