<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

// A USB or Bluetooth scanner types the code, then sends Enter (or Tab).
const props = defineProps({ label: String, busy: Boolean });
const emit = defineEmits(['scan']);
const value = ref('');
const input = ref(null);

const focus = () => input.value?.focus();

function submit() {
    const text = value.value.trim();
    value.value = '';
    if (text && !props.busy) emit('scan', text);
}

// Bring the cursor back after a tap elsewhere, unless the person moved to another control.
function regain() {
    setTimeout(() => {
        if (document.activeElement === document.body) focus();
    }, 150);
}
const onClick = () => regain();

onMounted(() => {
    nextTick(focus);
    document.addEventListener('click', onClick);
});
onBeforeUnmount(() => document.removeEventListener('click', onClick));
defineExpose({ focus });
</script>

<template>
    <label class="scanbox">
        <span>{{ label }}</span>
        <input ref="input" v-model="value" class="measured" type="text" autocomplete="off" spellcheck="false"
            autocapitalize="off" placeholder="Waiting for scanner" @blur="regain"
            @keydown.enter.prevent="submit" @keydown.tab="value && ($event.preventDefault(), submit())">
    </label>
</template>
