/**
 * Types of the internal REST API (/api/v1) and the public API, as built by
 * lib/Service/ViewBuilder.php and the controllers. Ids are UUIDs, times are
 * Unix timestamps (seconds), dates (due dates) are 'YYYY-MM-DD'.
 * Labels (`statusLabel`, `typeLabel` …) are already translated by the server.
 */

export type Timestamp = number

export interface UserRef {
	userId: string
	displayName: string
}

/** GET /users?search= */
export interface UserSearchResult extends UserRef {
	roles: string[]
}

export interface StatusOption {
	status: string
	label: string
}

/* ---------------------------------------------------------- committees */

export type CommitteeType = 'standing_committee' | 'finance_committee' | 'city_council' | 'special_committee'

/** meeting: 1, 2, 3 … on every agenda; committee_year: run on per committee, from 1 every year; committee: run on per committee. */
export type ItemNumbering = 'meeting' | 'committee_year' | 'committee'

export interface Committee {
	id: string
	name: string
	shortName: string | null
	description: string | null
	type: CommitteeType
	typeLabel: string
	active: boolean
	/** Nextcloud group whose secretaries manage the committee; null = every secretary. */
	secretariatGroup: string | null
	/** How agenda items are numbered (app setting). */
	itemNumbering: ItemNumbering
	/** Number of the committee's next new item (numbering per committee, per year: the current year). */
	nextItemNumber: number
	/** Whether the current user has secretariat privileges in this committee. */
	canManage: boolean
	createdAt: Timestamp
	updatedAt: Timestamp
}

/** Member of a committee's secretariat group; isSecretary = has the secretary or administrator role. */
export interface SecretariatMember {
	userId: string
	displayName: string
	isSecretary: boolean
}

export interface Party {
	id: string
	name: string
	listLetter: string | null
	groupLetter: string | null
}

export type MemberRole = 'chair' | 'vice_chair' | 'member' | 'substitute'

export interface CommitteeMember extends UserRef {
	id: string
	party: Party | null
	role: MemberRole
	roleLabel: string
	/** Membership period (YYYY-MM-DD, inclusive); null = open-ended. */
	validFrom: string | null
	validUntil: string | null
	/** Whether the membership is active today. */
	current: boolean
	createdAt: Timestamp
}

export interface Politician extends UserRef {
	id: string
	party: Party | null
	committees: { id: string, name: string }[]
	createdAt: Timestamp
	updatedAt: Timestamp
}

/* ------------------------------------------------------------- meetings */

export type MeetingStatus = 'planned' | 'agenda_preparation' | 'agenda_published' | 'in_progress' | 'completed'

export interface Meeting {
	id: string
	committee: { id: string, name: string, type: CommitteeType }
	title: string
	startsAt: Timestamp
	endsAt: Timestamp | null
	location: string | null
	status: MeetingStatus
	statusLabel: string
	manualTransitions: StatusOption[]
	createdAt: Timestamp
	updatedAt: Timestamp
}

export interface MeetingPermissions {
	edit: boolean
	delete: boolean
	changeStatus: boolean
	createItem: boolean
	publishAgenda: boolean
	readProtocol: boolean
	manageProtocol: boolean
	journalize: boolean
	publishPublicly: boolean
	readAudit: boolean
}

/* --------------------------------------------------------- agenda items */

export type ItemStatus = 'draft' | 'submitted' | 'approved' | 'published'
export type TreatmentStatus = 'pending' | 'decided' | 'forwarded'
export type DecisionType = 'approved' | 'rejected' | 'approved_with_amendments' | 'postponed' | 'referred'
export type AccessLevel = 'public' | 'internal' | 'confidential'

export interface AttachmentRef {
	documentId: string
	title: string
}

export interface Decision {
	id: string
	type: DecisionType
	label: string
	text: string | null
	decidedAt: Timestamp
	decidedBy: string
}

export interface ItemLink {
	itemId: string
	meetingId: string
	meetingTitle: string
	meetingStartsAt: Timestamp
	committeeName: string
}

export interface ItemPermissions {
	edit: boolean
	delete: boolean
	submit: boolean
	approve: boolean
	reject: boolean
	reorder: boolean
	manageAccess: boolean
	decide: boolean
	forward: boolean
}

/**
 * An agenda item. presentation, recommendation, legalBasis and financialImpact
 * are Markdown (see richtext.ts).
 */
export interface AgendaItem {
	id: string
	meetingId: string
	/** Position on the sent-out agenda; null until the item is published. */
	number: number | null
	title: string
	summary: string | null
	presentation: string | null
	recommendation: string | null
	legalBasis: string | null
	financialImpact: string | null
	attachments: AttachmentRef[]
	isPublic: boolean
	sortOrder: number
	status: ItemStatus
	statusLabel: string
	rejectionReason: string | null
	createdBy: string
	createdByName: string
	createdAt: Timestamp
	updatedAt: Timestamp
	case: {
		politicalCaseId: string
		opencaseCaseId: string
		caseNumber: string | null
		title: string | null
		status: 'open' | 'decided'
	} | null
	treatment: {
		id: string
		status: TreatmentStatus
		statusLabel: string
		treatedAt: Timestamp | null
		recommendation: string | null
	} | null
	decision: Decision | null
	forwardedFrom: ItemLink | null
	forwardedTo: ItemLink | null
	permissions: ItemPermissions
}

export interface TreatmentHistoryEntry {
	treatmentUuid: string
	isCurrent: boolean
	committee: { uuid: string, name: string }
	meeting: { uuid: string, title: string, startsAt: Timestamp }
	status: TreatmentStatus
	statusLabel: string
	restricted: boolean
	/** Only when the viewer may read that item: */
	itemUuid?: string
	itemTitle?: string
	recommendation?: string | null
	decision?: { type: DecisionType, label: string, text: string | null, decidedAt: Timestamp } | null
}

/** GET /items/{id} */
export interface AgendaItemDetail extends AgendaItem {
	meeting: Meeting
	history: TreatmentHistoryEntry[]
	openCaseLinks: { case: string | null, documents: Record<string, string> }
}

/** Compact item (GET /items, dashboard). */
export interface AgendaItemSummary {
	id: string
	title: string
	status: ItemStatus
	statusLabel: string
	rejectionReason: string | null
	caseNumber: string | null
	createdByName: string
	meeting: { id: string, title: string, startsAt: Timestamp, status: MeetingStatus, statusLabel: string, committeeName: string }
	updatedAt: Timestamp
}

export interface ItemAccessRule extends UserRef {
	id: string
	type: 'grant' | 'exclude'
	typeLabel: string
	reason: string | null
	createdBy: string
	createdAt: Timestamp
}

/* ------------------------------------------------------------ snapshots */

export interface PreviousTreatment {
	committeeName: string
	meetingStartsAt: Timestamp
	recommendation?: string | null
	isPublic?: boolean
	decisionType: DecisionType
	decisionLabel: string
	decisionText: string | null
}

export interface SnapshotItem {
	uuid: string
	number: number
	title: string
	isPublic: boolean
	/** Closed item the viewer may not read: only number and title. */
	restricted?: boolean
	caseReference: { politicalCaseUuid: string, opencaseCaseId: string, caseNumber: string | null } | null
	summary: string | null
	presentation: string | null
	recommendation: string | null
	legalBasis: string | null
	financialImpact: string | null
	attachments: { documentId: string, title: string, versionId: string | null, versionNumber: number | null, accessLevel: AccessLevel }[]
	previousTreatments: PreviousTreatment[]
}

export interface Snapshot {
	id: string
	version: number
	contentHash: string
	createdBy: string
	createdByName: string
	createdAt: Timestamp
	/** Only when a single snapshot is requested. */
	content?: {
		schema: number
		/** 'markdown' since v0.8; older snapshots have plain text. */
		textFormat?: 'markdown'
		version: number
		municipality: string
		committee: { uuid: string, name: string, type: CommitteeType }
		meeting: { uuid: string, title: string, startsAt: Timestamp, endsAt: Timestamp | null, location: string | null }
		items: SnapshotItem[]
	}
	verified?: boolean | null
}

/* ------------------------------------------------------------ protocols */

export type ProtocolStatus = 'draft' | 'approved'

/** password: strict password confirmation; declaration: ticked declaration + typed name (logins without a Nextcloud password, e.g. OpenID Connect or SAML). */
export type SigningMethod = 'password' | 'declaration'

export interface SigningStatus {
	signable: boolean
	canSign: boolean
	signed: boolean
	signatures: { id: string, userId: string, displayName: string, signedAt: Timestamp, method: SigningMethod, valid: boolean }[]
	members: (UserRef & { signed: boolean })[]
	/** How the current user signs. */
	method: SigningMethod
	/** The current user's display name: the name to type when signing by declaration. */
	signerName: string | null
}

export interface Protocol {
	id: string
	version: number
	status: ProtocolStatus
	statusLabel: string
	contentHash: string
	generatedBy: string
	generatedAt: Timestamp
	approvedBy: string | null
	approvedByName: string | null
	approvedAt: Timestamp | null
	/** GET /protocols/{id} only: */
	html?: string
	filtered?: boolean
	verified?: boolean | null
	signing?: SigningStatus
}

export interface Journalization {
	id: string
	opencaseCaseId: string
	status: 'pending' | 'succeeded' | 'failed'
	statusLabel: string
	externalRef: string | null
	errorMessage: string | null
	attempts: number
	createdAt: Timestamp
	updatedAt: Timestamp
}

export interface JournalizationResult {
	created: number
	skipped: number
	failed: number
	journalizations: Journalization[]
}

export interface Publication {
	id: string
	status: 'published' | 'withdrawn'
	statusLabel: string
	agendaVersion: number | null
	protocolVersion: number | null
	hasDecisions: boolean
	publishedBy: string
	publishedAt: Timestamp
	withdrawnAt: Timestamp | null
}

/* ------------------------------------------------------------ follow-up */

export type FollowUpStatus = 'open' | 'in_progress' | 'done' | 'cancelled'

export interface FollowUp {
	id: string
	title: string
	description: string | null
	responsible: UserRef | null
	dueDate: string | null
	overdue: boolean
	status: FollowUpStatus
	statusLabel: string
	statusNote: string | null
	createdBy: string
	createdByName: string
	createdAt: Timestamp
	updatedAt: Timestamp
	completedAt: Timestamp | null
	completedByName: string | null
	permissions: { edit: boolean, delete: boolean, updateStatus: boolean, cancel: boolean }
	/** Overview (GET /follow-ups) only: */
	item?: { id: string, title: string, canOpen: boolean }
	meeting?: { id: string, title: string, startsAt: Timestamp }
	committeeName?: string
	decisionLabel?: string | null
}

/* ----------------------------------------------------------- attachments */

export interface AttachmentFiles {
	documentId: string
	title: string
	accessLevel: AccessLevel
	files: { id: string, filename: string, mimeType: string, size: number, version: number | null }[]
	sentOutVersion: { agendaVersion: number, versionId: string | null, versionNumber: number | null } | null
	currentVersion: { versionId: string | null, versionNumber: number | null } | null
	changedSinceSentOut: boolean
	viaAgenda: boolean
}

/* ------------------------------------------------------------- OpenCase */

export interface OpenCaseDocument {
	id: string
	caseId: string
	title: string
	documentType: string | null
	accessLevel: AccessLevel
	latestVersion: { versionId: string, versionNumber: number, createdAt: Timestamp | null, checksum: string | null } | null
}

export type OpenCaseDocumentVersion = NonNullable<OpenCaseDocument['latestVersion']>

/** GET /opencase/documents/{id} */
export interface OpenCaseDocumentDetail extends OpenCaseDocument {
	versions: OpenCaseDocumentVersion[]
}

export interface OpenCaseCase {
	id: string
	caseNumber: string
	title: string
	description: string | null
	status: string
	responsibleUnit: string | null
	documents: OpenCaseDocument[]
}

/** GET /opencase/search */
export interface OpenCaseSearchResult {
	adapter: string
	simulated: boolean
	results: OpenCaseCase[]
}

/* ----------------------------------------------------------------- misc */

export interface AuditEvent {
	id: string
	occurredAt: Timestamp
	userId: string | null
	userName: string | null
	action: string
	objectType: string
	objectId: string
	meetingId: string | null
	metadata: Record<string, unknown>
}

export interface DashboardTask {
	id: string
	kind: string
	tone: 'danger' | 'warning' | 'info' | 'success'
	dueAt: Timestamp | null
	meeting: { id: string, title: string, committeeName: string, startsAt: Timestamp } | null
	item?: { id: string, title: string }
	count?: number
	version?: number
	approvedAt?: Timestamp | null
	protocolExists?: boolean
	reason?: string
}

export interface Dashboard {
	now: Timestamp
	kpis: { id: string, count: number, overdue?: number }[]
	upcomingMeetings: Meeting[]
	attention: DashboardTask[]
	myItems: AgendaItemSummary[]
	myItemsTotal: number
	recentDecisions: { itemId: string, itemTitle: string, meeting: { id: string, title: string, committeeName: string, startsAt: Timestamp }, decision: { type: DecisionType, label: string, decidedAt: Timestamp } }[]
	system: { openCaseAdapter: string, openCaseSimulated: boolean, openCaseAvailable: boolean, openCaseVersion: string | null, failedJournalizations: number } | null
}

/* --------------------------------------------------------------- public */

export interface PublicMeetingSummary {
	meeting: { uuid: string, title: string, startsAt: Timestamp | null, location: string | null }
	committee: { name: string, type: string }
	municipality: string
	hasDecisions: boolean
	itemCount: number
	publishedAt: Timestamp
}

export interface PublicItem {
	number: number
	closed: boolean
	title: string
	caseNumber?: string | null
	summary?: string | null
	presentation?: string | null
	recommendation?: string | null
	legalBasis?: string | null
	financialImpact?: string | null
	attachments?: { title: string, versionNumber: number | null }[]
	previousTreatments?: PreviousTreatment[]
	decision?: { type: string, label: string, text: string | null } | null
}

/** GET /api/public/v1/meetings/{id} */
export interface PublicMeeting {
	schema: number
	textFormat?: 'markdown' | 'plain'
	municipality: string
	committee: { name: string, type: string }
	meeting: { uuid: string, title: string, startsAt: Timestamp | null, location: string | null }
	agendaVersion: number
	protocolVersion: number | null
	hasDecisions: boolean
	items: PublicItem[]
	publishedAt: Timestamp
}

/* ------------------------------------------------------- meeting page */

/** GET /meetings/{id} */
export interface MeetingDetail {
	meeting: Meeting
	items: AgendaItem[]
	snapshots: Snapshot[]
	state: { agendaChanged: boolean, protocolStatus: ProtocolStatus | null, publiclyPublished: boolean }
	permissions: MeetingPermissions
}
