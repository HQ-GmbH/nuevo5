<!-- SPDX-License-Identifier: MIT-0 -->
<script setup>
import { ref } from 'vue';

defineProps({ orderNumber: { type: String, required: true } });
const count = ref(1);
</script>

<template>
  <p class="acme-example-box">
    {{ orderNumber }}: {{ count }}
    <button type="button" class="btn" aria-label="+1" @click="count += 1">+</button>
  </p>
</template>

<style>
.acme-example-box {
  margin: 1rem 0;
}
</style>
