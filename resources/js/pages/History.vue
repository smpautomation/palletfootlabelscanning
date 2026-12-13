<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import AppLayout from '../layouts/AppLayout.vue';

const props = defineProps({ records: Object, filters: Object });
const empty = { from: '', to: '', result: '', invoice: '', fg: '', person: '' };
const form = reactive({ ...empty, ...props.filters });

const clean = () => Object.fromEntries(Object.entries(form).filter(([, v]) => v));
const apply = () => router.get('/history', clean(), { preserveState: true });
function reset() {
    Object.assign(form, empty);
    apply();
}
// Export uses the filters that are applied to the table.
const query = computed(() => new URLSearchParams(props.filters).toString());
</script>

<template>
    <AppLayout>
        <h1 class="small">Scan history</h1>

        <form class="panel filters" @submit.prevent="apply">
            <label class="field"><span>From</span><input v-model="form.from" type="date"></label>
            <label class="field"><span>To</span><input v-model="form.to" type="date"></label>
            <label class="field"><span>Result</span>
                <select v-model="form.result">
                    <option value="">All</option>
                    <option value="PASS">PASS</option>
                    <option value="MISMATCH">MISMATCH</option>
                </select>
            </label>
            <label class="field"><span>Invoice number</span><input v-model="form.invoice"></label>
            <label class="field"><span>Model or FG code</span><input v-model="form.fg"></label>
            <label class="field"><span>Operator or PIC</span><input v-model="form.person"></label>
            <div class="buttons">
                <button class="btn btn-primary">Filter</button>
                <button type="button" class="btn" @click="reset">Clear</button>
                <a class="btn" :href="`/history/export/xlsx?${query}`">Export Excel</a>
                <a class="btn" :href="`/history/export/csv?${query}`">Export CSV</a>
            </div>
        </form>

        <div class="panel table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Date and time</th><th>Invoice</th><th>Set</th><th>Model</th><th>Box label</th>
                        <th>Pallet foot</th><th>Shipping</th><th>Result</th><th>Operator</th><th>PIC and remarks</th>
                        <th>Station</th><th>Batch</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in records.data" :key="r.id" :class="{ 'row-bad': r.result === 'MISMATCH' }">
                        <td class="measured">{{ r.time }}</td>
                        <td class="measured">{{ r.invoice }}</td>
                        <td class="measured">{{ r.set }}</td>
                        <td>{{ r.model }}<br><span class="measured">{{ r.fg }}</span></td>
                        <td class="measured">{{ r.box ?? '' }}</td>
                        <td class="measured">{{ r.pallet ?? '' }}</td>
                        <td class="measured">{{ r.shipping ?? '' }}</td>
                        <td><span class="chip" :class="r.result === 'PASS' ? 'ok' : 'bad'">{{ r.result }}</span></td>
                        <td class="person">{{ r.operator }}<br><span class="measured">{{ r.operator_no }}</span></td>
                        <td>
                            <template v-if="r.pic">
                                <span class="person">{{ r.pic }}</span><br>{{ r.remarks }}
                            </template>
                        </td>
                        <td class="measured">{{ r.station }}</td>
                        <td>{{ r.batch }}</td>
                    </tr>
                    <tr v-if="!records.data.length">
                        <td colspan="12">No scans match these filters.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav class="pages" aria-label="Pages">
            <Link v-if="records.prev_page_url" :href="records.prev_page_url" class="btn">Previous</Link>
            <span>Page {{ records.current_page }} of {{ records.last_page }}, {{ records.total }} records</span>
            <Link v-if="records.next_page_url" :href="records.next_page_url" class="btn">Next</Link>
        </nav>
    </AppLayout>
</template>
