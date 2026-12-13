import axios from '@nextcloud/axios'
import { withStrictPasswordConfirmation } from '@nextcloud/password-confirmation'
import '@nextcloud/password-confirmation/style.css'
import { generateUrl } from '@nextcloud/router'
import { t } from './l10n'

/**
 * Thin client for the internal OpenAgenda REST API (session + CSRF token via @nextcloud/axios).
 * The server is the only authority for permissions; the UI merely hides actions.
 * @param path API path below /api/v1
 */
const base = (path: string) => generateUrl('/apps/openagenda/api/v1' + path)

export interface ApiError {
	message: string
	fields: Record<string, string>
	status: number
}

export function toApiError(error: unknown): ApiError {
	// eslint-disable-next-line @typescript-eslint/no-explicit-any
	const response = (error as any)?.response
	return {
		message: response?.data?.error ?? t('A network error occurred. Try again.'),
		fields: response?.data?.fields ?? {},
		status: response?.status ?? 0,
	}
}

export async function get<T = unknown>(path: string, params?: Record<string, unknown>): Promise<T> {
	const { data } = await axios.get(base(path), { params })
	return data
}

export async function post<T = unknown>(path: string, body?: unknown): Promise<T> {
	const { data } = await axios.post(base(path), body ?? {})
	return data
}

export async function put<T = unknown>(path: string, body?: unknown): Promise<T> {
	const { data } = await axios.put(base(path), body ?? {})
	return data
}

export async function del<T = unknown>(path: string): Promise<T> {
	const { data } = await axios.delete(base(path))
	return data
}

export function protocolHtmlUrl(protocolId: string): string {
	return generateUrl('/apps/openagenda/protocols/{id}/html', { id: protocolId })
}

export function protocolPdfUrl(protocolId: string): string {
	return generateUrl('/apps/openagenda/protocols/{id}/pdf', { id: protocolId })
}

/**
 * Sign a protocol. The server requires the password in this very request
 * (strict password confirmation); Nextcloud's dialog asks for it.
 * @param protocolId UUID of the approved protocol version
 */
export async function signProtocol<T = unknown>(protocolId: string): Promise<T> {
	return withStrictPasswordConfirmation(async (client) => {
		const { data } = await client.post(base('/protocols/' + encodeURIComponent(protocolId) + '/signatures'), {})
		return data
	}, { text: t('Enter your password to sign the protocol electronically.') })
}

/**
 * Sign a protocol by declaration (for users without a Nextcloud password, e.g. OpenID Connect or SAML logins).
 * @param protocolId UUID of the approved protocol version
 * @param typedName the user's full name as typed
 * @param contentHash content hash of the version shown to the user
 */
export async function signProtocolByDeclaration<T = unknown>(protocolId: string, typedName: string, contentHash: string): Promise<T> {
	return post<T>('/protocols/' + encodeURIComponent(protocolId) + '/signatures/declaration', { confirmed: true, typedName, contentHash })
}

export function publicPortalUrl(): string {
	return generateUrl('/apps/openagenda/public')
}
