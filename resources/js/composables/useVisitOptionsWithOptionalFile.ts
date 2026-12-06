/**
 * Inertia: use multipart only when a file is present; otherwise keep JSON visit (avoids empty multipart quirks).
 */
export function hasUploadedFile(file: File | null | undefined): boolean {
  return file instanceof File
}

export function visitOptionsWithOptionalFile<T extends Record<string, unknown>>(
  file: File | null | undefined,
  options: T = {} as T,
): T & { forceFormData?: boolean } {
  const out = { ...options } as T & { forceFormData?: boolean }
  if (hasUploadedFile(file))
    out.forceFormData = true

  return out
}
