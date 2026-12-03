import { atriumStatus } from '../utils/atriumStatus'

/**
 * The field errors of a failed API call: a 422's `errors` (`{ field:
 * [message, …] }`, which ofetch reads into `data`), keyed by field. Empty
 * for any other failure.
 *
 * Internal to the SDK's own components (the share dialog and the grid's
 * settings form, D-016), so it sits beside them rather than in `utils/`:
 * every value export there becomes an auto-import from
 * `@refactor-circus/atrium`, which does not export this.
 */
export function atriumFieldErrors(error: unknown): Record<string, string[]> {
  if (atriumStatus(error) !== 422) {
    return {}
  }

  const body = (error as { data?: unknown }).data
  const errors = typeof body === 'object' && body !== null ? (body as { errors?: unknown }).errors : undefined

  if (typeof errors !== 'object' || errors === null) {
    return {}
  }

  return Object.fromEntries(Object.entries(errors as Record<string, unknown>)
    .filter(([, messages]) => Array.isArray(messages) && messages.length > 0)
    .map(([field, messages]) => [field, (messages as unknown[]).map(String)]))
}
