<script setup>
import { computed, ref, watch } from 'vue'

import MaterialIcon from '@/components/base/MaterialIcon.vue'

/**
 * Ảnh bìa khóa học (COURSE-COVER) – theo thẻ khóa học của Stitch "Danh mục khóa học" (ảnh ở đầu thẻ).
 *
 * - Có coverUrl (admin đã tải ảnh) → <img> lazy, object-cover. Ảnh lỗi → chuyển sang hình minh họa.
 * - Chưa có ảnh → hình minh họa tự sinh: nền gradient theo bảng màu hệ thống (chọn ổn định theo tên môn) + biểu tượng
 *   theo từ khóa của môn học. Hình trang trí: aria-hidden, không chứa dữ liệu.
 */
const props = defineProps({
  coverUrl: { type: String, default: null },
  subject: { type: String, default: '' },
  title: { type: String, default: '' },
  /** card: đầu thẻ khóa học; banner: đầu trang chi tiết; thumb: ảnh nhỏ trong danh sách admin */
  variant: {
    type: String,
    default: 'card',
    validator: (value) => ['card', 'banner', 'thumb'].includes(value),
  },
})

const failed = ref(false)
watch(
  () => props.coverUrl,
  () => (failed.value = false),
)
const showImage = computed(() => Boolean(props.coverUrl) && !failed.value)

const PALETTES = [
  'from-secondary to-ai-accent',
  'from-primary-container to-secondary',
  'from-ai-accent to-secondary-container',
  'from-on-secondary-fixed-variant to-status-ai',
  'from-primary to-on-secondary-fixed-variant',
  'from-status-success to-secondary',
]

/** Từ khóa (không dấu, chữ thường) → biểu tượng Material Symbols */
const ICON_RULES = [
  [/co so du lieu|csdl|database|sql/, 'database'],
  [/lap trinh|python|java|web|code|phan mem/, 'code'],
  [/tri tue nhan tao|machine|hoc may|\bai\b|du lieu lon|data/, 'psychology'],
  [/mang|network|bao mat|an toan/, 'lan'],
  [/toan|giai tich|dai so|xac suat|thong ke/, 'functions'],
  [/vat ly|hoa|sinh hoc/, 'science'],
  [/tieng anh|ngoai ngu|english/, 'translate'],
  [/kinh te|quan tri|marketing|tai chinh/, 'monitoring'],
  [/he thong|may tinh|kien truc/, 'memory'],
  [/tin hoc|cong nghe thong tin/, 'computer'],
]

function normalize(text) {
  return (text ?? '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
    .toLowerCase()
}

const seedText = computed(() => normalize(props.subject || props.title))
const palette = computed(() => {
  let hash = 0
  for (const char of seedText.value) hash = (hash * 31 + char.charCodeAt(0)) >>> 0
  return PALETTES[hash % PALETTES.length]
})
const icon = computed(
  () => ICON_RULES.find(([pattern]) => pattern.test(seedText.value))?.[1] ?? 'school',
)

const sizeClass = computed(
  () =>
    ({
      card: 'h-32 w-full',
      banner: 'h-40 w-full sm:h-48',
      thumb: 'size-14 shrink-0 rounded-lg',
    })[props.variant],
)
const iconSize = computed(() => ({ card: 44, banner: 56, thumb: 26 })[props.variant])
</script>

<template>
  <div class="relative overflow-hidden" :class="sizeClass" data-testid="course-cover">
    <img
      v-if="showImage"
      :src="coverUrl"
      alt=""
      loading="lazy"
      decoding="async"
      class="size-full object-cover"
      data-cover="image"
      @error="failed = true"
    />
    <div
      v-else
      class="flex size-full items-center justify-center bg-gradient-to-br text-white"
      :class="palette"
      aria-hidden="true"
      data-cover="illustration"
    >
      <template v-if="variant !== 'thumb'">
        <span class="absolute -top-8 -right-6 size-32 rounded-full bg-white/10" />
        <span class="absolute -bottom-10 -left-8 size-28 rounded-full bg-white/10" />
        <span class="absolute right-10 bottom-4 size-10 rounded-full border border-white/25" />
      </template>
      <MaterialIcon :name="icon" :size="iconSize" class="relative drop-shadow-sm" />
    </div>
  </div>
</template>
