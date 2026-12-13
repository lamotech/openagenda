<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain;

use OCA\OpenAgenda\Domain\Enum\DecisionType;
use OCA\OpenAgenda\Domain\Enum\MeetingStatus;
use OCA\OpenAgenda\Domain\Enum\TreatmentStatus;
use OCA\OpenAgenda\Domain\Exception\ConflictException;
use OCA\OpenAgenda\Domain\Exception\InvalidTransitionException;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\L10n;

/**
 * Rules for forwarding ("videreførelse") a treated agenda item to another committee.
 */
final class ForwardingRules {
	public function assertCanForward(
		TreatmentStatus $sourceTreatmentStatus,
		?DecisionType $sourceDecision,
		int $sourceCommitteeId,
		int $sourceMeetingStartsAt,
		int $targetCommitteeId,
		bool $targetCommitteeActive,
		MeetingStatus $targetMeetingStatus,
		int $targetMeetingStartsAt,
		bool $hasPoliticalCase,
	): void {
		if ($sourceTreatmentStatus === TreatmentStatus::Forwarded) {
			throw new ConflictException(L10n::t('The item has already been forwarded.'));
		}
		if ($sourceTreatmentStatus !== TreatmentStatus::Decided || $sourceDecision === null) {
			throw new InvalidTransitionException(L10n::t('The item must be decided before it can be forwarded.'));
		}
		if (!$sourceDecision->allowsForwarding()) {
			throw new InvalidTransitionException(L10n::t('A postponed item cannot be forwarded.'));
		}
		if (!$hasPoliticalCase) {
			throw new ValidationException(['meetingId' => L10n::t('Only items with a case reference can be forwarded.')]);
		}
		if ($sourceCommitteeId === $targetCommitteeId) {
			throw new ValidationException(['meetingId' => L10n::t('The item must be forwarded to another committee.')]);
		}
		if (!$targetCommitteeActive) {
			throw new ValidationException(['meetingId' => L10n::t('The selected committee is not active.')]);
		}
		if (!$targetMeetingStatus->isOpenForSubmissions()) {
			throw new ValidationException(['meetingId' => L10n::t('The selected meeting accepts no more items (the agenda has been published).')]);
		}
		if ($targetMeetingStartsAt <= $sourceMeetingStartsAt) {
			throw new ValidationException(['meetingId' => L10n::t('The selected meeting must be after the current meeting.')]);
		}
	}
}
