<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain;

/**
 * Facts about one user's relation to one agenda item, resolved by the
 * application layer and evaluated by the AccessPolicy.
 */
final class ItemAccessContext {
	public function __construct(
		/** The user is a member of the committee whose meeting the item is on. */
		public readonly bool $isCommitteeMember = false,
		/** The secretariat has explicitly granted the user access to this item. */
		public readonly bool $isGranted = false,
		/** The user is excluded from this item (e.g. disqualification). */
		public readonly bool $isExcluded = false,
	) {
	}
}
