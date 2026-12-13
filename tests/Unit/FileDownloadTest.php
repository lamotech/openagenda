<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Unit;

use OCA\OpenAgenda\Controller\FileDownload;
use OCA\OpenAgenda\OpenCase\Dto\OpenCaseFile;
use OCA\OpenAgenda\OpenCase\Dto\OpenCaseFileContent;
use PHPUnit\Framework\TestCase;

/** Files open in the browser, but active formats only inside a CSP sandbox. */
final class FileDownloadTest extends TestCase {
	/** @return array<string, string> the headers the response itself sets */
	private function headers(string $mimeType, string $filename = 'bilag.pdf'): array {
		$stream = fopen('php://memory', 'r+b');
		$response = FileDownload::response(new OpenCaseFileContent(new OpenCaseFile('f1', $filename, $mimeType, 1, 1), $stream));
		$property = new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers');
		return $property->getValue($response);
	}

	public function testPassiveFormatsOpenInline(): void {
		$h = $this->headers('application/pdf', 'Lokalplan æøå.pdf');
		$this->assertStringStartsWith('inline; ', $h['Content-Disposition']);
		$this->assertStringContainsString("filename*=UTF-8''Lokalplan%20%C3%A6%C3%B8%C3%A5.pdf", $h['Content-Disposition']);
		$this->assertSame('nosniff', $h['X-Content-Type-Options']);
		$this->assertArrayNotHasKey('Content-Security-Policy', $h, 'Nextcloud\'s strict default CSP applies');
		$this->assertSame('text/plain; charset=utf-8', $this->headers('text/plain')['Content-Type']);
	}

	public function testActiveFormatsOpenInsideASandbox(): void {
		foreach (['text/html', 'image/svg+xml', 'application/xml', 'TEXT/HTML; charset=iso-8859-1'] as $type) {
			$h = $this->headers($type, 'x.html');
			$this->assertStringStartsWith('inline; ', $h['Content-Disposition'], $type);
			$this->assertStringStartsWith('sandbox;', $h['Content-Security-Policy'], $type);
			$this->assertStringContainsString("default-src 'none'", $h['Content-Security-Policy']);
			$this->assertStringNotContainsString('allow-scripts', $h['Content-Security-Policy']);
		}
	}

	public function testOtherFormatsAreDownloaded(): void {
		foreach (['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/octet-stream', 'application/javascript', 'not a type', ''] as $type) {
			$h = $this->headers($type, 'x.docx');
			$this->assertStringStartsWith('attachment; ', $h['Content-Disposition'], $type);
		}
		$this->assertSame('application/octet-stream', $this->headers('text/html"><script>')['Content-Type']);
	}

	public function testDownloadCanBeForced(): void {
		$stream = fopen('php://memory', 'r+b');
		$response = FileDownload::response(new OpenCaseFileContent(new OpenCaseFile('f1', 'p.html', 'text/html', 1, 1), $stream), true);
		$h = (new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers'))->getValue($response);
		$this->assertStringStartsWith('attachment; ', $h['Content-Disposition']);
	}

	public function testHeaderInjectionInFilenameIsRemoved(): void {
		$h = $this->headers('application/pdf', "a\"\r\nSet-Cookie: x.pdf");
		$this->assertStringNotContainsString("\n", $h['Content-Disposition']);
		$this->assertStringNotContainsString('"S', $h['Content-Disposition']);
	}
}
