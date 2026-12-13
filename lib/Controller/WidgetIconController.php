<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Small SVG icons for the Nextcloud dashboard widgets: status-coloured symbols
 * and date tiles. Only fixed, whitelisted shapes and colours are rendered; the
 * output contains no user data apart from a validated date.
 */
class WidgetIconController extends Controller {
	/** Material Design Icons (Apache 2.0), 24x24 paths. */
	private const ICONS = [
		'alert' => 'M11,15H13V17H11V15M11,7H13V13H11V7M12,2C6.47,2 2,6.5 2,12A10,10 0 0,0 12,22A10,10 0 0,0 22,12A10,10 0 0,0 12,2M12,20A8,8 0 0,1 4,12A8,8 0 0,1 12,4A8,8 0 0,1 20,12A8,8 0 0,1 12,20Z',
		'clock' => 'M12,20A8,8 0 0,0 20,12A8,8 0 0,0 12,4A8,8 0 0,0 4,12A8,8 0 0,0 12,20M12,2A10,10 0 0,1 22,12A10,10 0 0,1 12,22C6.47,22 2,17.5 2,12A10,10 0 0,1 12,2M12.5,7V12.25L17,14.92L16.25,16.15L11,13V7H12.5Z',
		'clipboard' => 'M19,3H14.82C14.4,1.84 13.3,1 12,1C10.7,1 9.6,1.84 9.18,3H5A2,2 0 0,0 3,5V19A2,2 0 0,0 5,21H19A2,2 0 0,0 21,19V5A2,2 0 0,0 19,3M12,3A1,1 0 0,1 13,4A1,1 0 0,1 12,5A1,1 0 0,1 11,4A1,1 0 0,1 12,3M7,7H17V5H19V19H5V5H7V7M7.5,13.5L9,12L11,14L15.5,9.5L17,11L11,17L7.5,13.5Z',
		'check' => 'M12 2C6.5 2 2 6.5 2 12S6.5 22 12 22 22 17.5 22 12 17.5 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20M16.59 7.58L10 14.17L7.41 11.59L6 13L10 17L18 9L16.59 7.58Z',
		'send' => 'M4 6.03L11.5 9.25L4 8.25L4 6.03M11.5 14.75L4 17.97V15.75L11.5 14.75M2 3L2 10L17 12L2 14L2 21L23 12L2 3Z',
		'protocol' => 'M8,12H16V14H8V12M10,20H6V4H13V9H18V12.1L20,10.1V8L14,2H6A2,2 0 0,0 4,4V20A2,2 0 0,0 6,22H10V20M8,18H12.1L13,17.1V16H8V18M20.2,13C20.3,13 20.5,13.1 20.6,13.2L21.9,14.5C22.1,14.7 22.1,15.1 21.9,15.3L20.9,16.3L18.8,14.2L19.8,13.2C19.9,13.1 20,13 20.2,13M20.2,16.9L14.1,23H12V20.9L18.1,14.8L20.2,16.9Z',
		'earth' => 'M17.9,17.39C17.64,16.59 16.89,16 16,16H15V13A1,1 0 0,0 14,12H8V10H10A1,1 0 0,0 11,9V7H13A2,2 0 0,0 15,5V4.59C17.93,5.77 20,8.64 20,12C20,14.08 19.2,15.97 17.9,17.39M11,19.93C7.05,19.44 4,16.08 4,12C4,11.38 4.08,10.78 4.21,10.21L9,15V16A2,2 0 0,0 11,18M12,2A10,10 0 0,0 2,12A10,10 0 0,0 12,22A10,10 0 0,0 22,12A10,10 0 0,0 12,2Z',
		'undo' => 'M13.5,7A6.5,6.5 0 0,1 20,13.5A6.5,6.5 0 0,1 13.5,20H10V18H13.5C16,18 18,16 18,13.5C18,11 16,9 13.5,9H7.83L10.91,12.09L9.5,13.5L4,8L9.5,2.5L10.92,3.91L7.83,7H13.5M6,18H8V20H6V18Z',
		'document' => 'M6,2A2,2 0 0,0 4,4V20A2,2 0 0,0 6,22H18A2,2 0 0,0 20,20V8L14,2H6M6,4H13V9H18V20H6V4M8,12V14H16V12H8M8,16V18H13V16H8Z',
		'server' => 'M13,19H14A1,1 0 0,1 15,20H22V22H15A1,1 0 0,1 14,23H10A1,1 0 0,1 9,22H2V20H9A1,1 0 0,1 10,19H11V17H4A1,1 0 0,1 3,16V12A1,1 0 0,1 4,11H20A1,1 0 0,1 21,12V16A1,1 0 0,1 20,17H13V19M4,3H20A1,1 0 0,1 21,4V8A1,1 0 0,1 20,9H4A1,1 0 0,1 3,8V4A1,1 0 0,1 4,3M9,7H10V5H9V7M9,15H10V13H9V15M5,5V7H7V5H5M5,13V15H7V13H5Z',
	];

	/** Colours readable on both light and dark backgrounds (Nextcloud status colours). */
	public const TONES = [
		'danger' => '#d91812',
		'warning' => '#b88700',
		'info' => '#0071ad',
		'success' => '#2d7b41',
		'neutral' => '#6b6b6b',
	];

	public function __construct(
		string $appName,
		IRequest $request,
		private IL10N $l,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[OpenAPI(OpenAPI::SCOPE_IGNORE)]
	#[FrontpageRoute(verb: 'GET', url: '/widget-icons/symbol/{name}/{tone}.svg')]
	public function icon(string $name, string $tone): DataDisplayResponse {
		if (!isset(self::ICONS[$name], self::TONES[$tone])) {
			return new DataDisplayResponse('', Http::STATUS_NOT_FOUND);
		}
		$color = self::TONES[$tone];
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" width="32" height="32">'
			. '<rect width="32" height="32" rx="8" fill="' . $color . '" fill-opacity="0.14"/>'
			. '<path transform="translate(4 4)" fill="' . $color . '" d="' . self::ICONS[$name] . '"/></svg>';
		return $this->svg($svg);
	}

	/** A date tile ("03 / DEC") for a meeting in the upcoming meetings widget. */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[OpenAPI(OpenAPI::SCOPE_IGNORE)]
	#[FrontpageRoute(verb: 'GET', url: '/widget-icons/date/{date}/{tone}.svg', requirements: ['date' => '\\d{4}-\\d{2}-\\d{2}'])]
	public function date(string $date, string $tone): DataDisplayResponse {
		$day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
		if ($day === false || $day->format('Y-m-d') !== $date) {
			return new DataDisplayResponse('', Http::STATUS_NOT_FOUND);
		}
		$color = self::TONES[$tone] ?? self::TONES['neutral'];
		$month = mb_strtoupper(rtrim($this->monthName($day), '.'));
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 44 44" width="44" height="44">'
			. '<rect width="44" height="44" rx="8" fill="#7f7f7f" fill-opacity="0.14"/>'
			. '<rect x="12" y="38" width="20" height="3" rx="1.5" fill="' . $color . '"/>'
			. '<text x="22" y="21" text-anchor="middle" font-family="sans-serif" font-size="17" font-weight="700" fill="#5c5c5c">' . $day->format('d') . '</text>'
			. '<text x="22" y="32" text-anchor="middle" font-family="sans-serif" font-size="9" fill="#7a7a7a">' . htmlspecialchars($month, ENT_XML1) . '</text>'
			. '</svg>';
		return $this->svg($svg);
	}

	private function monthName(\DateTimeImmutable $day): string {
		$formatter = new \IntlDateFormatter($this->l->getLocaleCode(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', null, 'LLL');
		return (string)$formatter->format($day);
	}

	private function svg(string $svg): DataDisplayResponse {
		$response = new DataDisplayResponse($svg, Http::STATUS_OK, ['Content-Type' => 'image/svg+xml']);
		$response->cacheFor(86400);
		return $response;
	}
}
