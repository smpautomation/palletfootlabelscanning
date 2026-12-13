<script setup>
import { useForm } from '@inertiajs/vue3';
import { nextTick, onMounted, ref } from 'vue';
import ScanInput from './ScanInput.vue';

defineProps({ mismatch: Object, set: Number, total: Number });

const dialog = ref(null);
const remarksBox = ref(null);
const picName = ref('');
const form = useForm({ pic: '', remarks: '' });

// showModal() keeps the keyboard and clicks inside. Cancel is blocked, so Esc cannot close it.
function open() {
    if (dialog.value && !dialog.value.open) dialog.value.showModal();
}
onMounted(open);

function checkPic(barcode) {
    form.pic = barcode;
    form.post('/scan/pic', {
        preserveScroll: true,
        preserveState: true,
        onSuccess: (page) => {
            picName.value = page.props.event?.name ?? '';
            nextTick(() => remarksBox.value?.focus());
        },
    });
}

const submit = () => form.post('/scan/resolve', { preserveScroll: true, preserveState: true });
</script>

<template>
    <dialog ref="dialog" class="mismatch" aria-labelledby="mm-title" @cancel.prevent @close="open"
        @keydown.esc.prevent>
        <div class="mismatch-head" role="alert">
            <h1 id="mm-title">MISMATCH</h1>
            <p>Scanning has stopped. Call your PIC.</p>
        </div>
        <div class="mismatch-body">
            <p>Wrong code on the <strong>{{ mismatch.label.toLowerCase() }}</strong>, set {{ set }} of {{ total }}.</p>
            <dl class="compare">
                <div class="row-bad">
                    <dt>Scanned</dt>
                    <dd class="measured">{{ mismatch.value }}</dd>
                </div>
                <div class="row-ok">
                    <dt>Expected, {{ mismatch.model }}</dt>
                    <dd class="measured">{{ mismatch.expected }}</dd>
                </div>
            </dl>

            <template v-if="!picName">
                <ScanInput label="PIC: scan your ID" :busy="form.processing" @scan="checkPic" />
            </template>
            <form v-else @submit.prevent="submit">
                <p class="person">PIC {{ picName }}</p>
                <label class="field">
                    <span>Reason for the mismatch</span>
                    <textarea ref="remarksBox" v-model="form.remarks" rows="3" maxlength="500" required />
                </label>
                <button class="btn btn-primary" :disabled="form.processing">Save and end this batch</button>
            </form>
            <p v-if="form.errors.pic" class="error" role="alert">{{ form.errors.pic }}</p>
            <p v-if="form.errors.remarks" class="error" role="alert">{{ form.errors.remarks }}</p>
        </div>
    </dialog>
</template>
