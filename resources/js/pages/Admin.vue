<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../Layouts/AppLayout.vue';

defineProps({ fgModels: Array, people: Array, openBatches: Array });

const editing = ref(null);
const model = useForm({ fg_code: '', name: '' });
const person = useForm({ type: '00', id_no: '', name: '' });

function edit(m) {
    editing.value = m.id;
    model.clearErrors();
    model.fg_code = m.fg_code;
    model.name = m.name;
}
function stopEdit() {
    editing.value = null;
    model.clearErrors();
    model.fg_code = '';
    model.name = '';
}
function saveModel() {
    const options = { preserveScroll: true, onSuccess: stopEdit };
    editing.value ? model.put(`/admin/models/${editing.value}`, options) : model.post('/admin/models', options);
}
const savePerson = () => person.post('/admin/people', {
    preserveScroll: true,
    onSuccess: () => { person.id_no = ''; person.name = ''; },
});

function remove(url, what) {
    if (window.confirm(`Delete ${what}?`)) router.delete(url, { preserveScroll: true });
}
function release(b) {
    if (window.confirm(`End the unfinished batch at station ${b.station}? The operator must start again.`)) {
        router.post(`/admin/batches/${b.id}/release`, {}, { preserveScroll: true });
    }
}
</script>

<template>
    <AppLayout>
        <h1 class="small">Admin</h1>

        <section class="panel">
            <h2>Models</h2>
            <form class="filters" @submit.prevent="saveModel">
                <label class="field"><span>FG code, up to 8 characters</span>
                    <input v-model="model.fg_code" class="measured" maxlength="8" required></label>
                <label class="field"><span>Model name</span><input v-model="model.name" maxlength="100" required></label>
                <div class="buttons">
                    <button class="btn btn-primary" :disabled="model.processing">{{ editing ? 'Save changes' : 'Register model' }}</button>
                    <button v-if="editing" type="button" class="btn" @click="stopEdit">Stop editing</button>
                </div>
            </form>
            <p v-for="(message, key) in model.errors" :key="key" class="error" role="alert">{{ message }}</p>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>FG code</th><th>Model name</th><th>Actions</th></tr></thead>
                    <tbody>
                        <tr v-for="m in fgModels" :key="m.id">
                            <td class="measured">{{ m.fg_code }}</td>
                            <td>{{ m.name }}</td>
                            <td class="actions">
                                <button class="btn" @click="edit(m)">Edit</button>
                                <button class="btn" @click="remove(`/admin/models/${m.id}`, m.name)">Delete</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <h2>Operator and PIC IDs</h2>
            <form class="filters" @submit.prevent="savePerson">
                <label class="field"><span>Role</span>
                    <select v-model="person.type">
                        <option value="00">Operator (00)</option>
                        <option value="01">PIC (01)</option>
                    </select></label>
                <label class="field"><span>ID number</span><input v-model="person.id_no" class="measured" maxlength="50" required></label>
                <label class="field"><span>Name</span><input v-model="person.name" maxlength="100" required></label>
                <div class="buttons"><button class="btn btn-primary" :disabled="person.processing">Register ID</button></div>
            </form>
            <p v-for="(message, key) in person.errors" :key="key" class="error" role="alert">{{ message }}</p>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Role</th><th>ID number</th><th>Name</th><th>Actions</th></tr></thead>
                    <tbody>
                        <tr v-for="p in people" :key="p.id">
                            <td>{{ p.type === '01' ? 'PIC' : 'Operator' }}</td>
                            <td class="measured">{{ p.id_no }}</td>
                            <td class="person">{{ p.name }}</td>
                            <td><button class="btn" @click="remove(`/admin/people/${p.id}`, p.name)">Delete</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <h2>Unfinished batches</h2>
            <p>Release a batch only if its station cannot continue.</p>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Station</th><th>Operator</th><th>Invoice</th><th>State</th><th>Started</th><th>Actions</th></tr></thead>
                    <tbody>
                        <tr v-for="b in openBatches" :key="b.id">
                            <td class="measured">{{ b.station }}</td>
                            <td class="person">{{ b.operator }}</td>
                            <td class="measured">{{ b.invoice }}</td>
                            <td>{{ b.status === 'locked' ? 'Locked by mismatch' : b.status === 'setup' ? 'Being set up' : 'Scanning' }}</td>
                            <td class="measured">{{ b.started }}</td>
                            <td><button class="btn" @click="release(b)">Release</button></td>
                        </tr>
                        <tr v-if="!openBatches.length"><td colspan="6">None.</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AppLayout>
</template>
