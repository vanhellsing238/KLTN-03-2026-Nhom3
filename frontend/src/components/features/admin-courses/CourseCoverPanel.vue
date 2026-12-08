<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'

import BaseAlert from '@/components/base/BaseAlert.vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseCard from '@/components/base/BaseCard.vue'
import CourseCover from '@/components/features/student-courses/CourseCover.vue'
import { removeCourseCover, uploadCourseCover } from '@/services/adminCourseService'
import { normalizeCourseApiError } from '@/services/courseApiError'
import { formatFileSize } from '@/utils/format'

/**
 * Ảnh bìa khóa học (COURSE-COVER) – admin tải ảnh JPG/PNG/WebP ≤ 2 MB hoặc bỏ ảnh (sinh viên thấy hình minh họa tự
 * sinh theo môn học). Đổi được cả khi khóa học đã công bố/có sinh viên đăng ký. Backend kiểm tra lại định dạng theo nội
 * dung tệp và kích thước ảnh (200×100 – 4000×4000 px).
 */
const props = defineProps({
  course: { type: Object, required: true },
})

const emit = defineEmits(['updated'])

const ACCEPT = 'image/jpeg,image/png,image/webp'
const MAX_BYTES = 2 * 1024 * 1024

const fileInputRef = ref(null)
const file = ref(null)
const previewUrl = ref(null)
const fileError = ref('')
const busy = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const shownUrl = computed(() => previewUrl.value ?? props.course.coverUrl)

function clearPreview() {
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = null
}

onBeforeUnmount(clearPreview)

function validate(selected) {
  if (!selected) return 'Vui lòng chọn ảnh bìa.'
  if (!ACCEPT.split(',').includes(selected.type)) return 'Chỉ chấp nhận ảnh JPG, PNG hoặc WebP.'
  if (selected.size > MAX_BYTES) return 'Ảnh bìa không được vượt quá 2 MB.'
  return ''
}

function onFileChange(event) {
  const selected = event.target.files?.[0] ?? null
  clearPreview()
  successMessage.value = ''
  errorMessage.value = ''
  file.value = selected
  fileError.value = selected ? validate(selected) : ''
  if (selected && !fileError.value) previewUrl.value = URL.createObjectURL(selected)
}

function resetPicker() {
  file.value = null
  clearPreview()
  if (fileInputRef.value) fileInputRef.value.value = ''
}

async function upload() {
  if (busy.value) return
  fileError.value = validate(file.value)
  if (fileError.value) return
  busy.value = true
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const updated = await uploadCourseCover(props.course.id, file.value)
    resetPicker()
    successMessage.value = 'Đã cập nhật ảnh bìa.'
    emit('updated', updated)
  } catch (error) {
    const apiError = normalizeCourseApiError(error, { notFoundMessage: 'Không tìm thấy khóa học.' })
    fileError.value = apiError.fieldErrors.image ?? ''
    errorMessage.value = fileError.value ? '' : apiError.message
  } finally {
    busy.value = false
  }
}

async function remove() {
  if (busy.value) return
  busy.value = true
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const updated = await removeCourseCover(props.course.id)
    resetPicker()
    successMessage.value = 'Đã bỏ ảnh bìa. Khóa học hiển thị hình minh họa theo môn học.'
    emit('updated', updated)
  } catch (error) {
    errorMessage.value = normalizeCourseApiError(error, {
      notFoundMessage: 'Không tìm thấy khóa học.',
    }).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <BaseCard class="flex flex-col gap-space-md" data-testid="course-cover-panel">
    <div class="flex flex-col gap-1">
      <h2 class="font-headline-sm text-headline-sm text-on-surface">Ảnh bìa</h2>
      <p class="font-body-sm text-body-sm text-on-surface-variant">
        Hiển thị ở đầu thẻ khóa học và trang chi tiết. JPG, PNG hoặc WebP, tối đa 2 MB, nên dùng ảnh
        ngang (khoảng 1200 × 600 px). Chưa có ảnh thì hiển thị hình minh họa theo môn học.
      </p>
    </div>
    <div class="grid gap-space-md md:grid-cols-[minmax(0,320px)_1fr] md:items-start">
      <div class="overflow-hidden rounded-xl border border-outline-variant/30">
        <CourseCover :cover-url="shownUrl" :subject="course.subject" :title="course.title" />
      </div>
      <div class="flex flex-col gap-space-sm">
        <label
          class="font-label-md text-label-md font-semibold text-on-surface"
          for="course-cover-file"
        >
          Chọn ảnh mới
        </label>
        <input
          id="course-cover-file"
          ref="fileInputRef"
          type="file"
          :accept="ACCEPT"
          :disabled="busy"
          :aria-invalid="fileError ? 'true' : undefined"
          class="block w-full rounded-lg border border-outline-variant/30 bg-surface-container-low font-body-sm text-body-sm text-on-surface file:mr-space-sm file:border-0 file:bg-surface-container-high file:px-space-sm file:py-2 file:font-label-md file:text-label-md"
          data-testid="course-cover-input"
          @change="onFileChange"
        />
        <p v-if="fileError" class="text-[12px] leading-4 text-error" role="alert">
          {{ fileError }}
        </p>
        <p v-else-if="file" class="text-[12px] leading-4 text-on-surface-variant">
          {{ file.name }} · {{ formatFileSize(file.size) }} (xem trước bên trái)
        </p>
        <BaseAlert v-if="errorMessage" tone="error">{{ errorMessage }}</BaseAlert>
        <BaseAlert v-if="successMessage" tone="success">{{ successMessage }}</BaseAlert>
        <div class="flex flex-wrap gap-space-sm">
          <BaseButton
            variant="dark"
            icon-left="upload"
            :loading="busy && Boolean(file)"
            :disabled="!file || Boolean(fileError) || busy"
            data-testid="course-cover-upload"
            @click="upload"
          >
            Tải ảnh lên
          </BaseButton>
          <BaseButton
            v-if="course.coverUrl"
            variant="ghost"
            icon-left="hide_image"
            :disabled="busy"
            data-testid="course-cover-remove"
            @click="remove"
          >
            Bỏ ảnh bìa
          </BaseButton>
        </div>
      </div>
    </div>
  </BaseCard>
</template>
