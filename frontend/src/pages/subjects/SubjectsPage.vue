<script setup>
import { computed, onMounted, reactive, ref } from 'vue'

import BaseAlert from '@/components/base/BaseAlert.vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseInput from '@/components/base/BaseInput.vue'
import BaseModal from '@/components/base/BaseModal.vue'
import BaseTextarea from '@/components/base/BaseTextarea.vue'
import EmptyState from '@/components/base/EmptyState.vue'
import MaterialIcon from '@/components/base/MaterialIcon.vue'
import SkeletonBlock from '@/components/base/SkeletonBlock.vue'
import { normalizeApiError } from '@/services/apiError'
import {
  createSubject,
  deleteSubject,
  listMySubjects,
  SUBJECT_DESCRIPTION_MAX,
  SUBJECT_FIELD_MAP,
  SUBJECT_NAME_MAX,
  updateSubject,
  validateSubjectDescription,
  validateSubjectName,
} from '@/services/subjectService'
import { formatDateTime } from '@/utils/format'

/**
 * "Môn học của tôi" (MÔN-HỌC-1): tạo, sửa, xóa môn học cá nhân để nhóm tài liệu. Chưa có thiết kế Stitch – dùng
 * component và bố cục chung của các trang sinh viên.
 *
 * - Đổi tên môn: backend cập nhật tên môn của mọi tài liệu thuộc môn (bộ lọc tài liệu theo môn vẫn đúng).
 * - Xóa môn: chỉ được khi môn không còn tài liệu (backend 409 subject_in_use) – tài liệu không bao giờ bị xóa theo môn.
 * - Tải tài liệu với tên môn chưa có cũng tự tạo môn ở đây.
 */
const subjects = ref([])
const status = ref('loading') // loading | ready | error
const loadError = ref('')
const notice = ref({ tone: 'success', text: '' })

const totalDocuments = computed(() =>
  subjects.value.reduce((sum, subject) => sum + subject.documentsCount, 0),
)

async function load() {
  status.value = 'loading'
  loadError.value = ''
  try {
    subjects.value = await listMySubjects()
    status.value = 'ready'
  } catch (error) {
    loadError.value = normalizeApiError(error).message
    status.value = 'error'
  }
}

onMounted(load)

// ---------- Tạo / sửa ----------
const editor = reactive({ open: false, subject: null, name: '', description: '' })
const editorErrors = reactive({ name: '', description: '' })
const editorBusy = ref(false)
const editorError = ref('')

const isEditorOpen = computed({
  get: () => editor.open,
  set: (open) => {
    if (!open && !editorBusy.value) editor.open = false
  },
})

function openEditor(subject = null) {
  editor.subject = subject
  editor.name = subject?.name ?? ''
  editor.description = subject?.description ?? ''
  editorErrors.name = ''
  editorErrors.description = ''
  editorError.value = ''
  editor.open = true
}

async function saveEditor() {
  if (editorBusy.value) return
  editorErrors.name = validateSubjectName(editor.name)
  editorErrors.description = validateSubjectDescription(editor.description)
  editorError.value = ''
  if (editorErrors.name || editorErrors.description) return

  editorBusy.value = true
  try {
    const editing = editor.subject
    const saved = editing
      ? await updateSubject(editing.id, { name: editor.name, description: editor.description })
      : await createSubject({ name: editor.name, description: editor.description })
    editor.open = false
    notice.value = {
      tone: 'success',
      text: editing ? `Đã cập nhật môn “${saved.name}”.` : `Đã thêm môn “${saved.name}”.`,
    }
    await load()
  } catch (error) {
    const apiError = normalizeApiError(error, SUBJECT_FIELD_MAP)
    editorErrors.name = apiError.fieldErrors.name ?? ''
    editorErrors.description = apiError.fieldErrors.description ?? ''
    editorError.value = editorErrors.name || editorErrors.description ? '' : apiError.message
  } finally {
    editorBusy.value = false
  }
}

// ---------- Xóa ----------
const removing = ref(null)
const removeBusy = ref(false)
const removeError = ref('')

const isRemoveOpen = computed({
  get: () => removing.value !== null,
  set: (open) => {
    if (!open && !removeBusy.value) removing.value = null
  },
})

function openRemove(subject) {
  removeError.value = ''
  removing.value = subject
}

async function confirmRemove() {
  if (removeBusy.value || !removing.value) return
  const subject = removing.value
  removeBusy.value = true
  removeError.value = ''
  try {
    await deleteSubject(subject.id)
    removing.value = null
    notice.value = { tone: 'success', text: `Đã xóa môn “${subject.name}”.` }
    await load()
  } catch (error) {
    const apiError = normalizeApiError(error)
    removeError.value =
      apiError.code === 'subject_in_use'
        ? 'Môn học còn tài liệu. Hãy xóa các tài liệu của môn này trước khi xóa môn.'
        : apiError.status === 404
          ? 'Môn học không còn tồn tại.'
          : apiError.message
  } finally {
    removeBusy.value = false
  }
}
</script>

<template>
  <div class="mx-auto flex w-full max-w-7xl flex-col gap-space-xl" data-testid="subjects-page">
    <header class="flex flex-col gap-space-sm sm:flex-row sm:items-end sm:justify-between">
      <div class="flex flex-col gap-space-xs">
        <h1 class="font-headline-lg text-headline-lg text-on-surface">Môn học của tôi</h1>
        <p class="max-w-2xl font-body-md text-body-md text-on-surface-variant">
          Tạo môn học để nhóm tài liệu cá nhân. Khi tải tài liệu, chọn môn có sẵn hoặc nhập tên môn
          mới – môn mới sẽ tự được thêm vào đây.
        </p>
      </div>
      <BaseButton icon-left="add" data-testid="subject-create" @click="openEditor()">
        Thêm môn học
      </BaseButton>
    </header>

    <BaseAlert v-if="notice.text" :tone="notice.tone" data-testid="subject-notice">
      {{ notice.text }}
    </BaseAlert>

    <div
      v-if="status === 'loading'"
      class="grid gap-space-md md:grid-cols-2 xl:grid-cols-3"
      aria-busy="true"
      aria-label="Đang tải môn học"
    >
      <SkeletonBlock v-for="index in 3" :key="index" class="h-40 rounded-xl" />
    </div>
    <BaseAlert v-else-if="status === 'error'" tone="error" title="Không tải được môn học">
      {{ loadError }}
      <div class="mt-space-sm">
        <BaseButton variant="secondary" size="sm" icon-left="refresh" @click="load"
          >Thử lại</BaseButton
        >
      </div>
    </BaseAlert>
    <EmptyState
      v-else-if="subjects.length === 0"
      icon="library_books"
      title="Bạn chưa có môn học nào"
      description="Thêm môn học đầu tiên, hoặc tải tài liệu lên kèm tên môn để môn được tạo tự động."
    >
      <BaseButton variant="dark" icon-left="add" @click="openEditor()">Thêm môn học</BaseButton>
    </EmptyState>
    <template v-else>
      <p class="font-body-sm text-body-sm text-on-surface-variant" data-testid="subject-summary">
        {{ subjects.length }} môn học · {{ totalDocuments }} tài liệu
      </p>
      <ul class="grid gap-space-md md:grid-cols-2 xl:grid-cols-3" data-testid="subject-list">
        <li
          v-for="subject in subjects"
          :key="subject.id"
          class="flex flex-col gap-space-sm rounded-xl bg-surface-container-lowest p-space-md shadow-sm"
          data-testid="subject-card"
        >
          <div class="flex items-start gap-space-sm">
            <span
              class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-secondary-container text-on-secondary-container"
            >
              <MaterialIcon name="library_books" :size="22" />
            </span>
            <div class="min-w-0 flex-1">
              <h2
                class="font-label-lg text-label-lg break-words text-on-surface"
                data-testid="subject-name"
              >
                {{ subject.name }}
              </h2>
              <p class="font-body-sm text-body-sm text-on-surface-variant">
                {{ subject.documentsCount }} tài liệu · Tạo {{ formatDateTime(subject.createdAt) }}
              </p>
            </div>
          </div>
          <p
            v-if="subject.description"
            class="font-body-sm text-body-sm break-words whitespace-pre-line text-on-surface-variant"
          >
            {{ subject.description }}
          </p>
          <div class="mt-auto flex flex-wrap gap-space-xs pt-space-xs">
            <BaseButton
              size="sm"
              variant="soft"
              icon-left="menu_book"
              :to="{ name: 'documents', query: { subject: subject.name } }"
            >
              Xem tài liệu
            </BaseButton>
            <BaseButton
              size="sm"
              variant="ghost"
              icon-left="edit"
              data-testid="subject-edit"
              @click="openEditor(subject)"
            >
              Sửa
            </BaseButton>
            <BaseButton
              size="sm"
              variant="ghost"
              icon-left="delete"
              data-testid="subject-delete"
              @click="openRemove(subject)"
            >
              Xóa
            </BaseButton>
          </div>
        </li>
      </ul>
    </template>

    <BaseModal v-model:open="isEditorOpen" :title="editor.subject ? 'Sửa môn học' : 'Thêm môn học'">
      <form
        id="subject-editor-form"
        class="flex flex-col gap-space-md"
        novalidate
        @submit.prevent="saveEditor"
      >
        <BaseAlert v-if="editorError" tone="error">{{ editorError }}</BaseAlert>
        <BaseInput
          v-model="editor.name"
          label="Tên môn học"
          icon-left="library_books"
          placeholder="Vd: Cơ sở dữ liệu"
          required
          :maxlength="SUBJECT_NAME_MAX"
          :error="editorErrors.name"
          :disabled="editorBusy"
          data-testid="subject-name-input"
        />
        <BaseTextarea
          v-model="editor.description"
          label="Mô tả"
          :rows="3"
          :max-length="SUBJECT_DESCRIPTION_MAX"
          :error="editorErrors.description"
          :disabled="editorBusy"
          placeholder="Ghi chú ngắn về môn học (không bắt buộc)"
        />
        <p
          v-if="editor.subject && editor.subject.documentsCount > 0"
          class="font-body-sm text-body-sm text-on-surface-variant"
        >
          Đổi tên sẽ cập nhật tên môn của {{ editor.subject.documentsCount }} tài liệu thuộc môn
          này.
        </p>
      </form>
      <template #footer>
        <BaseButton variant="secondary" :disabled="editorBusy" @click="isEditorOpen = false">
          Hủy
        </BaseButton>
        <BaseButton
          type="submit"
          form="subject-editor-form"
          icon-left="save"
          :loading="editorBusy"
          data-testid="subject-save"
        >
          {{ editor.subject ? 'Lưu thay đổi' : 'Thêm môn học' }}
        </BaseButton>
      </template>
    </BaseModal>

    <BaseModal v-model:open="isRemoveOpen" title="Xóa môn học?">
      <div class="flex flex-col gap-space-sm font-body-md text-body-md text-on-surface-variant">
        <BaseAlert v-if="removeError" tone="error" data-testid="subject-delete-error">
          {{ removeError }}
        </BaseAlert>
        <p v-if="removing">
          Môn <strong class="text-on-surface">“{{ removing.name }}”</strong> sẽ bị xóa. Chỉ xóa được
          môn không còn tài liệu; tài liệu không bao giờ bị xóa theo môn.
        </p>
      </div>
      <template #footer>
        <BaseButton variant="secondary" :disabled="removeBusy" @click="isRemoveOpen = false">
          Hủy
        </BaseButton>
        <BaseButton
          variant="danger"
          icon-left="delete"
          :loading="removeBusy"
          data-testid="subject-confirm-delete"
          @click="confirmRemove"
        >
          Xóa môn học
        </BaseButton>
      </template>
    </BaseModal>
  </div>
</template>
