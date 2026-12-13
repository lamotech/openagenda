<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Integration;

use OCP\IConfig;
use OCP\Server;

/**
 * Who can reach which routes, through the running server (like EndToEndHttpTest,
 * but independent of the OpenCase adapter).
 *
 * @group e2e
 */
final class AppAccessHttpTest extends IntegrationTestCase {
	private string $server;

	protected function setUp(): void {
		parent::setUp();
		$this->server = rtrim((string)Server::get(IConfig::class)->getSystemValue('overwrite.cli.url', ''), '/');
		if ($this->server === '' || !function_exists('curl_init')) {
			$this->markTestSkipped('overwrite.cli.url or ext-curl not available');
		}
		if ($this->get(null, '/status.php')[0] === 0) {
			$this->markTestSkipped('Nextcloud is not reachable at ' . $this->server);
		}
	}

	/** @return array{0: int, 1: string} status and body */
	private function get(?string $role, string $path, string $accept = 'application/json'): array {
		$ch = curl_init($this->server . $path);
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HTTPHEADER => ['Accept: ' . $accept, 'OCS-APIRequest: true'],
			CURLOPT_TIMEOUT => 30,
		]);
		if ($role !== null) {
			$uid = self::$users[$role];
			curl_setopt($ch, CURLOPT_USERPWD, $uid . ':' . self::$passwords[$uid]);
		}
		$body = curl_exec($ch);
		$status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);
		return [$status, is_string($body) ? $body : ''];
	}

	private function app(?string $role, string $path, string $accept = 'application/json'): array {
		return $this->get($role, '/index.php/apps/openagenda' . $path, $accept);
	}

	public function testPublicRoutesWorkWithoutLogin(): void {
		[$status, $body] = $this->app(null, '/api/public/v1/meetings');
		$this->assertSame(200, $status);
		$this->assertIsArray(json_decode($body, true));
		$this->assertSame(200, $this->app(null, '/public', 'text/html')[0]);
		// The controller's own 404, not Nextcloud's "no such route" page.
		$this->assertSame([404, 'Not found'], $this->app(null, '/calendar/unknowntoken/mine.ics'));
	}

	public function testInternalRoutesRequireLogin(): void {
		$this->assertSame(401, $this->app(null, '/api/v1/me')[0]);
		$this->assertSame(401, $this->app(null, '/api/v1/meetings')[0]);
	}

	public function testInternalRoutesRequireARole(): void {
		foreach (['/api/v1/me', '/api/v1/meetings', '/api/v1/committees', '/api/v1/follow-ups'] as $path) {
			$this->assertSame(403, $this->app('nobody', $path)[0], $path);
			$this->assertSame(200, $this->app('caseworker', $path)[0], $path);
		}
		$this->assertSame(403, $this->app('nobody', '/', 'text/html')[0]);
		$this->assertSame(200, $this->app('caseworker', '/', 'text/html')[0]);
		$this->assertSame(200, $this->app('nobody', '/api/public/v1/meetings')[0]);
	}

	public function testTreatmentsForOpenCaseNeedNoRole(): void {
		// Passes the role check; the case itself does not exist.
		[$status, $body] = $this->app('nobody', '/api/v1/opencase/cases/00000000-0000-4000-8000-000000000000/treatments');
		$this->assertSame(404, $status, $body);
		$this->assertArrayHasKey('error', json_decode($body, true) ?? [], 'the controller answers, not the router');
	}

	public function testAppMenuShowsOpenAgendaOnlyToUsersWithARole(): void {
		$ids = function (string $role): array {
			[$status, $body] = $this->get($role, '/ocs/v2.php/core/navigation/apps?format=json');
			$this->assertSame(200, $status);
			return array_column(json_decode($body, true)['ocs']['data'], 'id');
		};
		$this->assertContains('openagenda', $ids('caseworker'));
		$this->assertNotContains('openagenda', $ids('nobody'));
	}
}
