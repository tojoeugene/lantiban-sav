<script setup lang="ts">
defineProps<{
    message?: string;
}>();
</script>

<template>
    <p v-show="message" class="text-[12.5px] text-destructive" role="alert">
        {{ message }}
    </p>
</template>
