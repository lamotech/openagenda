<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\OpenCase\Dto;

/** A physical file of an OpenCase document (a document may have several). */
final class OpenCaseFile implements \JsonSerializable {
	public function __construct(
		public readonly string $id,
		public readonly string $filename,
		public readonly string $mimeType,
		public readonly ?int $size,
		public readonly int $version,
	) {
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'filename' => $this->filename,
			'mimeType' => $this->mimeType,
			'size' => $this->size,
			'version' => $this->version,
		];
	}
}
