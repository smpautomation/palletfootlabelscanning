<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppLayout from '../layouts/AppLayout.vue';
import MismatchModal from '../components/MismatchModal.vue';
import ScanInput from '../components/ScanInput.vue';
import { play } from '../lib/sound';

const props = defineProps({ batch: Object, fgModels: Array, stepNames: Array, minGapMs: Number });
const page = usePage();

const busy = ref(false);
const toast = ref('');
const flash = ref(null);   // big PASS / OK banner
const finished = ref(null); // 'completed' or 'resolved' screen
const finishedCount = ref(0);
let timers = [];
const later = (fn, ms) => timers.push(setTimeout(fn, ms));
onBeforeUnmount(() => timers.forEach(clearTimeout));

watch(() => page.props.event?.id, () => {
    const e = page.props.event;
    if (!e) return;
    timers.forEach(clearTimeout);
    timers = [];
    toast.value = '';
    flash.value = null;
    busy.value = false;

    if (e.type === 'accept' || e.type === 'pass') {
        play(e.type);
        flash.value = e.type === 'pass' ? { big: 'PASS', small: `Set ${e.number} recorded` } : { big: 'OK', small: 'Next label' };
        busy.value = true; // ignore a second trigger pull
        later(() => { busy.value = false; flash.value = null; }, Math.max(props.minGapMs, e.type === 'pass' ? 2000 : 0));
    } else if (e.type === 'completed') {
        play('pass');
        finished.value = 'completed';
        finishedCount.value = e.count;
    } else if (e.type === 'resolved') {
        finished.value = 'resolved';
    } else if (e.type === 'mismatch') {
        play('mismatch');
    } else if (e.type === 'error') {
        play('error');
        toast.value = e.message;
        later(() => (toast.value = ''), 7000);
    }
}, { immediate: true });

const send = (url, data) => {
    busy.value = true;
    router.post(url, data, { preserveScroll: true, preserveState: true, onFinish: () => {
        if (!flash.value) busy.value = false;
    } });
};
const login = (barcode) => send('/scan/login', { barcode });
const scanLabel = (value) => send('/scan/label', { value, index: props.batch.index, step: props.batch.step });

// Step 2: invoice and ordered model list
const setup = useForm({ invoice_no: '', models: [] });
const picked = ref('');
const chosen = computed(() => setup.models.map((id) => props.fgModels.find((m) => m.id === id)));

function add() {
    if (picked.value) setup.models.push(picked.value);
    picked.value = '';
}
function move(i, by) {
    const [id] = setup.models.splice(i, 1);
    setup.models.splice(i + by, 0, id);
}
const start = () => setup.post('/scan/start', { preserveState: true });

// Cancelling
const askPic = ref(false);
const cancelForm = useForm({ pic: '' });
const started = computed(() => props.batch && (props.batch.index > 0 || props.batch.step > 0));

function cancel() {
    if (started.value) { askPic.value = true; return; }
    if (window.confirm('Cancel this batch and go back to the ID scan?')) doCancel('');
}
function doCancel(pic) {
    cancelForm.pic = pic;
    cancelForm.post('/scan/cancel', { preserveState: true, onSuccess: () => (askPic.value = false) });
}
watch(() => props.batch?.id, () => { setup.reset(); askPic.value = false; });

const current = computed(() => props.batch?.models?.[props.batch.index]);
</script>

<template>
    <AppLayout>
        <div v-if="toast" class="toast" role="alert">{{ toast }}</div>

        <!-- After a mismatch has been signed off -->
        <section v-if="finished === 'resolved' && !batch" class="panel result bad">
            <h1>Mismatch recorded</h1>
            <p class="lede">Fix the reason for mismatch and check all the labels again then rescan again in this website.</p>
            <button class="btn btn-primary" @click="finished = null">Start again</button>
        </section>

        <!-- Every set passed -->
        <section v-else-if="finished === 'completed' && !batch" class="panel result ok" role="status">
            <h1 class="verdict">PASS</h1>
            <p class="lede">All {{ finishedCount }} {{ finishedCount === 1 ? 'set' : 'sets' }} matched and are recorded.</p>
            <button class="btn btn-primary" @click="finished = null">Start a new batch</button>
        </section>

        <!-- Step 1: operator ID -->
        <section v-else-if="!batch" class="panel center">
            <h1>Scan your ID</h1>
            <p class="lede">Operators start here.</p>
            <ScanInput label="Operator ID barcode" :busy="busy" @scan="login" />
        </section>

        <!-- Step 2: invoice and models -->
        <section v-else-if="batch.status === 'setup'" class="panel">
            <p class="person">Operator {{ batch.operator }}</p>
            <h1>List what you will scan</h1>
            <form @submit.prevent="start">
                <label class="field">
                    <span>1. Invoice number</span>
                    <input v-model="setup.invoice_no" class="measured" maxlength="50" autocomplete="off" required
                        @keydown.enter.prevent>
                </label>
                <label class="field">
                    <span>2. Add each model, in the order you will scan</span>
                    <select v-model="picked" @change="add">
                        <option value="" disabled>Choose a model</option>
                        <option v-for="m in fgModels" :key="m.id" :value="m.id">{{ m.name }}, {{ m.fg_code }}</option>
                    </select>
                </label>
                <p v-if="!fgModels.length" class="error">No models are registered yet. Contact the admin.</p>
                <ol v-if="chosen.length" class="chosen">
                    <li v-for="(m, i) in chosen" :key="i">
                        <span class="num">{{ i + 1 }}</span>
                        <span>{{ m.name }} <span class="measured">{{ m.fg_code }}</span></span>
                        <span class="actions">
                            <button type="button" class="btn" :disabled="i === 0" @click="move(i, -1)">Up</button>
                            <button type="button" class="btn" :disabled="i === chosen.length - 1" @click="move(i, 1)">Down</button>
                            <button type="button" class="btn" @click="setup.models.splice(i, 1)">Remove</button>
                        </span>
                    </li>
                </ol>
                <p v-for="(message, key) in setup.errors" :key="key" class="error" role="alert">{{ message }}</p>
                <div class="buttons">
                    <button class="btn btn-primary" :disabled="setup.processing || !setup.models.length">
                        Start scanning {{ setup.models.length || '' }} {{ setup.models.length === 1 ? 'set' : 'sets' }}
                    </button>
                    <button type="button" class="btn" @click="cancel">Not you? Cancel</button>
                </div>
            </form>
        </section>

        <!-- Step 3: the labels -->
        <template v-else>
            <section class="panel">
                <p class="context">
                    <span class="person">Operator {{ batch.operator }}</span>
                    <span>Invoice <span class="measured">{{ batch.invoice }}</span></span>
                </p>
                <p class="progress">Set {{ batch.index + 1 }} of {{ batch.models.length }}</p>
                <h1>Scan the {{ stepNames[batch.step].toLowerCase() }}</h1>
                <p class="lede">{{ current.name }} <span class="measured code">{{ current.fg_code }}</span></p>

                <ol class="steps">
                    <li v-for="(name, i) in stepNames" :key="name"
                        :class="{ done: i < batch.step, now: i === batch.step }"
                        :aria-current="i === batch.step ? 'step' : undefined">
                        <span class="num">{{ i + 1 }}</span>
                        <span>{{ name }}</span>
                        <span class="state">{{ i < batch.step ? 'Matched' : i === batch.step ? 'Scan now' : 'Waiting' }}</span>
                    </li>
                </ol>

                <div v-if="flash" class="flash" role="status">
                    <strong>{{ flash.big }}</strong><span>{{ flash.small }}</span>
                </div>
                <ScanInput v-if="batch.status === 'scanning' && !askPic" :label="stepNames[batch.step]" :busy="busy"
                    @scan="scanLabel" />

                <div v-if="askPic" class="picask">
                    <ScanInput label="A PIC must scan their ID to cancel" :busy="cancelForm.processing" @scan="doCancel" />
                    <p v-if="cancelForm.errors.pic" class="error" role="alert">{{ cancelForm.errors.pic }}</p>
                    <button class="btn" @click="askPic = false">Keep scanning</button>
                </div>
                <button v-else class="btn" @click="cancel">Cancel batch</button>
            </section>

            <MismatchModal v-if="batch.status === 'locked'" :mismatch="batch.mismatch" :set="batch.index + 1"
                :total="batch.models.length" />
        </template>
    </AppLayout>
</template>
