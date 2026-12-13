<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCA\OpenAgenda\OpenCase\Dto\OpenCaseFileContent;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\StreamResponse;

/**
 * Streams an OpenCase file to the browser, opened in the browser where it can
 * show the format (PDF, images, text, HTML).
 *
 * Files come from case handling and may contain active content, so:
 * - formats that can run script (HTML, SVG, XML) are shown under a sandbox
 *   Content-Security-Policy: an opaque origin with no script, no forms and no
 *   network access, so they cannot act in OpenAgenda's (Nextcloud's) origin;
 * - all other formats outside a small list of passive types are delivered as
 *   attachments (the browser could not show them anyway);
 * - nosniff stops the browser from guessing a more dangerous type.
 */
final class FileDownload {
	/** Shown inline with Nextcloud's normal (strict) CSP. */
	private const PASSIVE_TYPES = [
		'application/pdf',
		'image/png',
		'image/jpeg',
		'image/gif',
		'image/webp',
		'image/bmp',
		'text/plain',
		'text/csv',
		'audio/mpeg',
		'audio/ogg',
		'audio/wav',
		'video/mp4',
		'video/webm',
	];

	/** Shown inline only inside the sandbox. */
	private const ACTIVE_TYPES = [
		'text/html',
		'application/xhtml+xml',
		'image/svg+xml',
		'text/xml',
		'application/xml',
	];

	/** No script, no plugins, no network; inline styles and embedded images only. */
	public const SANDBOX_CSP = "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:";

	public static function response(OpenCaseFileContent $content, bool $forceDownload = false): StreamResponse {
		$filename = str_replace(["\r", "\n", '"', '\\'], '', $content->file->filename);
		$ascii = preg_replace('/[^\x20-\x7E]/', '_', $filename) ?: 'download';
		$mimeType = strtolower(trim(explode(';', $content->file->mimeType)[0]));
		$mimeType = preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#', $mimeType) === 1 ? $mimeType : 'application/octet-stream';

		$passive = !$forceDownload && in_array($mimeType, self::PASSIVE_TYPES, true);
		$active = !$forceDownload && in_array($mimeType, self::ACTIVE_TYPES, true);
		$headers = [
			'Content-Type' => str_starts_with($mimeType, 'text/') ? $mimeType . '; charset=utf-8' : $mimeType,
			'Content-Disposition' => ($passive || $active ? 'inline' : 'attachment')
				. '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename),
			'X-Content-Type-Options' => 'nosniff',
		];
		if ($active) {
			$headers['Content-Security-Policy'] = self::SANDBOX_CSP;
		}
		$response = new StreamResponse($content->stream, Http::STATUS_OK, $headers);
		$response->cacheFor(0);
		return $response;
	}
}
