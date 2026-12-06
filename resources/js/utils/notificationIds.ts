/**
 * Matches Laravel `Str::isUuid` default pattern (any hex version nibble).
 * Broadcast fallbacks use `rt-*` ids — never persisted in `notifications` table.
 */
const LARAVEL_UUID_PATTERN = /^[\da-fA-F]{8}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{12}$/

export function isPersistedNotificationId(id: string): boolean {
  if (!id || id.startsWith('rt-'))
    return false
  return LARAVEL_UUID_PATTERN.test(id)
}
