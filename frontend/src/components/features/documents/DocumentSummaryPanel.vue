<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'

import BaseAlert from '@/components/base/BaseAlert.vue'
import BaseButton from '@/components/base/BaseButton.vue'
import BaseCard from '@/components/base/BaseCard.vue'
import MaterialIcon from '@/components/base/MaterialIcon.vue'
import SkeletonBlock from '@/components/base/SkeletonBlock.vue'
import StatusChip from '@/components/base/StatusChip.vue'
import { normalizeCourseApiError } from '@/services/courseApiError'
import { generateDocumentSummary, getDocumentSummary } from '@/services/documentService'
import { formatDateTime } from '@/utils/format'

/**
 * Tóm tắt AI của tài liệu cá nhân (AI-SUMMARY), theo khối "Điểm cốt lõi cần nhớ" và "Thuật ngữ" của Stitch
 * "Upload & Tóm tắt tài liệu". Không hiển thị các phần Stitch không có dữ liệu thật (độ chính xác, audio, mindmap).
 *
 * - Chỉ gọi AI khi sinh viên bấm nút; mỗi lần một request, không tự gửi lại.
 * - Tạo lại thất bại thì bản tóm tắt đang có vẫn được giữ (máy chủ cũng không ghi đè).
 * - Nội dung hiển thị dạng văn bản thuần (không v-html).
 */
const props = defineProps({
  document: { type: Object, required: true },
})
const emit = defineEmits(['refresh'])

const summary = ref(null)
const loadStatus = ref('idle') // idle | loading | ready | error
const loadError = ref('')
const generating = ref(false)
const generateError = ref('')
let requestId = 0

const canGenerate = computed(() => props.document.hasContent && loadStatus.value !== 'loading')

function messageOf(error) {
  return normalizeCourseApiError(error, {
    notFoundMessage: 'Tài liệu không tồn tại hoặc bạn không thể truy cập.',
  }).message
}

async function loadSummary() {
  const current = ++requestId
  loadStatus.value = 'loading'
  loadError.value = ''
  try {
    const result = await getDocumentSummary(props.document.id)
    if (current !== requestId) return
    summary.value = result
    loadStatus.value = 'ready'
  } catch (error) {
    if (current !== requestId) return
    loadError.value = messageOf(error)
    loadStatus.value = 'error'
  }
}

async function generate() {
  if (generating.value || !canGenerate.value) return
  const current = ++requestId
  generating.value = true
  generateError.value = ''
  try {
    const result = await generateDocumentSummary(props.document.id)
    if (current !== requestId) return
    summary.value = result
    loadStatus.value = 'ready'
    emit('refresh')
  } catch (error) {
    if (current !== requestId) return
    generateError.value = messageOf(error)
  } finally {
    if (current === requestId) generating.value = false
  }
}

// Đổi tài liệu → bỏ dữ liệu cũ và tải bản tóm tắt đã lưu (nếu có)
watch(
  () => props.document.id,
  () => {
    requestId++
    summary.value = null
    loadStatus.value = 'idle'
    generating.value = false
    generateError.value = ''
    if (props.document.hasSummary) loadSummary()
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  requestId++
})
</script>

<template>
  <BaseCard aria-labelledby="summary-heading" data-testid="document-summary">
    <div class="flex flex-col gap-space-md">
      <div class="flex flex-wrap items-center justify-between gap-space-sm">
        <div class="flex items-center gap-space-xs">
          <MaterialIcon name="auto_awesome" :size="20" class="text-ai-accent" />
          <h2 id="summary-heading" class="font-headline-sm text-headline-sm text-on-surface">
            Tóm tắt AI
          </h2>
          <StatusChip v-if="summary || document.hasSummary" tone="ai" icon="check"
            >Đã có tóm tắt</StatusChip
          >
          <StatusChip v-else tone="neutral" icon="schedule">Chưa có</StatusChip>
        </div>
        <BaseButton
          v-if="document.hasContent"
          :variant="summary ? 'secondary' : 'dark'"
          :icon-left="summary ? 'refresh' : 'auto_awesome'"
          :loading="generating"
          :disabled="generating || !canGenerate"
          data-testid="summary-generate"
          @click="generate"
        >
          {{ generating ? 'Đang tóm tắt...' : summary ? 'Tóm tắt lại' : 'Tóm tắt bằng AI' }}
        </BaseButton>
      </div>

      <BaseAlert v-if="generateError" tone="error" title="Chưa tóm tắt được tài liệu">
        {{ generateError }}
      </BaseAlert>

      <p v-if="generating" class="font-body-sm text-body-sm text-on-surface-variant" role="status">
        AI đang đọc tài liệu, có thể mất khoảng một phút. Vui lòng không rời trang.
      </p>

      <div
        v-if="loadStatus === 'loading' || (generating && !summary)"
        class="flex flex-col gap-space-sm"
        aria-busy="true"
      >
        <SkeletonBlock class="h-4 w-full" />
        <SkeletonBlock class="h-4 w-11/12" />
        <SkeletonBlock class="h-32 w-full" />
      </div>
      <BaseAlert v-else-if="loadStatus === 'error'" tone="error" title="Không tải được bản tóm tắt">
        {{ loadError }}
        <div class="mt-space-sm">
          <BaseButton variant="secondary" size="sm" icon-left="refresh" @click="loadSummary"
            >Thử lại</BaseButton
          >
        </div>
      </BaseAlert>

      <template v-else-if="summary">
        <p
          class="font-body-md text-body-md break-words whitespace-pre-line text-on-surface"
          data-testid="summary-overview"
        >
          {{ summary.overview }}
        </p>

        <section
          class="flex flex-col gap-space-xs rounded-xl bg-surface-container-high p-space-md"
          aria-labelledby="summary-points-heading"
        >
          <h3
            id="summary-points-heading"
            class="flex items-center gap-space-xs font-headline-sm text-headline-sm font-bold text-primary"
          >
            <MaterialIcon name="auto_awesome" :size="22" class="text-secondary" />
            {{ summary.keyPoints.length }} điểm cốt lõi cần nhớ
          </h3>
          <ol class="mt-1 flex flex-col gap-2">
            <li
              v-for="(point, index) in summary.keyPoints"
              :key="index"
              class="flex items-start gap-space-xs"
            >
              <span
                class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-secondary font-code-sm text-code-sm font-bold text-on-secondary"
                aria-hidden="true"
                >{{ index + 1 }}</span
              >
              <span class="min-w-0 font-body-md text-body-md break-words text-on-surface">
                <strong class="font-bold text-primary">{{ point.title }}:</strong>
                {{ point.description }}
              </span>
            </li>
          </ol>
        </section>

        <section
          v-if="summary.terms.length"
          class="flex flex-col gap-space-sm"
          aria-labelledby="summary-terms-heading"
        >
          <h3
            id="summary-terms-heading"
            class="flex items-center gap-2 font-headline-sm text-headline-sm font-bold text-primary"
          >
            <MaterialIcon name="lightbulb" :size="22" class="text-on-tertiary-container" />
            Thuật ngữ quan trọng
          </h3>
          <dl class="grid grid-cols-1 gap-space-sm md:grid-cols-2">
            <div
              v-for="(item, index) in summary.terms"
              :key="index"
              class="flex min-w-0 flex-col gap-1 rounded-lg bg-surface-container-low p-space-sm"
            >
              <dt class="font-label-lg text-label-lg font-bold break-words text-primary">
                {{ item.term }}
              </dt>
              <dd class="font-body-sm text-body-sm break-words text-on-surface-variant">
                {{ item.explanation }}
              </dd>
            </div>
          </dl>
        </section>

        <BaseAlert v-if="summary.inputTruncated" tone="warning">
          Tài liệu dài nên AI chỉ tóm tắt {{ summary.inputLimit.toLocaleString('vi-VN') }} ký tự
          đầu.
        </BaseAlert>
        <p class="flex items-start gap-space-xs font-body-sm text-body-sm text-on-surface-variant">
          <MaterialIcon name="info" :size="20" class="shrink-0 text-secondary" />
          <span>
            Nội dung do AI tạo<template v-if="summary.generatedAt">
              lúc {{ formatDateTime(summary.generatedAt) }}</template
            >, có thể chưa chính xác. Hãy đối chiếu với tài liệu gốc.
          </span>
        </p>
      </template>

      <p v-else-if="!document.hasContent" class="font-body-sm text-body-sm text-on-surface-variant">
        Cần trích xuất nội dung văn bản ở mục trên trước khi tóm tắt.
      </p>
      <p v-else-if="!generating" class="font-body-sm text-body-sm text-on-surface-variant">
        Bấm “Tóm tắt bằng AI” để nhận phần tổng quan, các điểm cốt lõi và thuật ngữ quan trọng của
        tài liệu.
      </p>
    </div>
  </BaseCard>
</template>
