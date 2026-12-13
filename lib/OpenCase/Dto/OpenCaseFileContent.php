<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\OpenCase\Dto;

/**
 * An opened file: metadata and a readable stream. The caller streams it to the
 * client and closes it (StreamResponse does that).
 */
final class OpenCaseFileContent {
	/**
	 * @param resource $stream
	 */
	public function __construct(
		public readonly OpenCaseFile $file,
		public readonly mixed $stream,
	) {
	}
}
