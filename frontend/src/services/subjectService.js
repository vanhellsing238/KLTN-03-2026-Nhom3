import { InvalidResponseError } from './apiError'
import http from './http'

/**
 * "Môn học của tôi" (backend MÔN-HỌC-1: auth:sanctum + role:student; môn của người khác → 404).
 *
 *   GET    /student/subjects          → 200 { data: Subject[] } (sắp theo tên)
 *   POST   /student/subjects          { name, description? }   → 201 { data: Subject }
 *   PATCH  /student/subjects/{id}     { name?, description? }  → 200 { data: Subject }
 *          (đổi tên → backend cập nhật tên môn của mọi tài liệu thuộc môn)
 *   DELETE /student/subjects/{id}     → 204 | 409 { code: 'subject_in_use' } khi môn còn tài liệu
 *
 * Subject: { id, name, description|null, documents_count, created_at, updated_at }
 * Tên môn duy nhất theo từng sinh viên, không phân biệt hoa/thường (422 errors.name).
 */
export const SUBJECTS_ENDPOINT = '/student/subjects'
export const SUBJECT_NAME_MAX = 100
export const SUBJECT_DESCRIPTION_MAX = 500
export const SUBJECT_FIELD_MAP = Object.freeze({ name: 'name', description: 'description' })

function toSubject(raw) {
  if (!raw || !Number.isInteger(raw.id) || typeof raw.name !== 'string') {
    throw new InvalidResponseError()
  }
  return {
    id: raw.id,
    name: raw.name,
    description: typeof raw.description === 'string' ? raw.description : '',
    documentsCount: Number.isInteger(raw.documents_count) ? raw.documents_count : 0,
    createdAt: raw.created_at ?? null,
    updatedAt: raw.updated_at ?? null,
  }
}

export async function listMySubjects() {
  const { data: body } = await http.get(SUBJECTS_ENDPOINT)
  if (!Array.isArray(body?.data)) throw new InvalidResponseError()
  return body.data.map(toSubject)
}

/** @param {{ name: string, description?: string }} input */
export async function createSubject({ name, description }) {
  const { data: body } = await http.post(SUBJECTS_ENDPOINT, {
    name: name.trim(),
    description: description?.trim() ?? '',
  })
  return toSubject(body?.data)
}

/** @param {number} id @param {{ name?: string, description?: string }} changes */
export async function updateSubject(id, changes) {
  const payload = {}
  if (changes.name !== undefined) payload.name = changes.name.trim()
  if (changes.description !== undefined) payload.description = changes.description.trim()
  const { data: body } = await http.patch(`${SUBJECTS_ENDPOINT}/${encodeURIComponent(id)}`, payload)
  return toSubject(body?.data)
}

export async function deleteSubject(id) {
  await http.delete(`${SUBJECTS_ENDPOINT}/${encodeURIComponent(id)}`)
}

/** Kiểm tra phía giao diện (backend kiểm tra lại, kể cả trùng tên). */
export function validateSubjectName(value) {
  const name = (value ?? '').trim()
  if (!name) return 'Vui lòng nhập tên môn học.'
  if (name.length > SUBJECT_NAME_MAX)
    return `Tên môn học không được vượt quá ${SUBJECT_NAME_MAX} ký tự.`
  return ''
}

export function validateSubjectDescription(value) {
  if ((value ?? '').trim().length > SUBJECT_DESCRIPTION_MAX)
    return `Mô tả không được vượt quá ${SUBJECT_DESCRIPTION_MAX} ký tự.`
  return ''
}
