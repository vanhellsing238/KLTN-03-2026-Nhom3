<template>
  <!--
    Nền trang: một màu xanh dương nhạt đồng nhất (không chuyển màu, không hoạ tiết), giúp header, thanh bên
    và các thẻ màu trắng tách rõ khỏi nền, kể cả khi trình chiếu trên màn lớn.
    Phủ toàn bộ chiều cao trang, nằm sau nội dung (layout cha có "isolate"), không nhận chuột, ẩn khi in.
  -->
  <div
    aria-hidden="true"
    class="app-backdrop pointer-events-none absolute inset-0 -z-10 print:hidden"
  />
</template>

<style scoped>
.app-backdrop {
  background-color: rgb(198 221 248);
}

@media (forced-colors: active) {
  .app-backdrop {
    display: none;
  }
}
</style>
