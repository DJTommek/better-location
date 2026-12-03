<?php declare(strict_types=1);

namespace Tests\Utils;

use App\Utils\Ingress;
use DJTommek\Coordinates\CoordinatesImmutable;
use PHPUnit\Framework\TestCase;

final class IngressTest extends TestCase
{
	public static function isGuidDataProvider(): array
	{
		return [
			[true, 'b9d1285bdf184780a79f1a00b68e893e.1c'],
			[true, '0BD94FAC5DE84105B6EEF6E7E1639AD9.12'],

			[false, ''],
			[false, 'fdasfdsafsd'],
			[false, 'b9d1285bdf184780a79f1a00b68e893e.1z'],
			[false, 'b9d1285bdf184780a79f1a00b68e893e1c'],
			[false, 'b9d1285bdf184780a79f1a00b68e893e.1cf'],
			[false, 'fb9d1285bdf184780a79f1a00b68e893e.1c'],
		];
	}

	/**
	 * @dataProvider isGuidDataProvider
	 */
	public function testIsGuid(bool $expectedIsValid, string $guid): void
	{
		$this->assertSame($expectedIsValid, Ingress::isGuid($guid));
	}

	public function testGenerateIntelMissionLink(): void
	{
		$this->assertSame(
			'https://intel.ingress.com/mission/b9d1285bdf184780a79f1a00b68e893e.1c',
			Ingress::generateIntelMissionLink('b9d1285bdf184780a79f1a00b68e893e.1c'),
		);
	}

	public function testGenerateIntelPortalLink(): void
	{
		$this->assertSame(
			'https://intel.ingress.com/intel?pll=50.087451,14.420671',
			Ingress::generateIntelPortalLink(50.087451, 14.420671),
		);
	}

	public function testGeneratePrimePortalLink(): void
	{
		$this->assertSame(
			'https://link.ingress.com/portal/0bd94fac5de84105b6eef6e7e1639ad9.12',
			(string)Ingress::generatePrimePortalLink('0bd94fac5de84105b6eef6e7e1639ad9.12'),
		);
	}

	public function testGeneratePrimeMissionLink(): void
	{
		$this->assertSame(
			'https://link.ingress.com/mission/b9d1285bdf184780a79f1a00b68e893e.1c',
			(string)Ingress::generatePrimeMissionLink('b9d1285bdf184780a79f1a00b68e893e.1c'),
		);
	}
}
