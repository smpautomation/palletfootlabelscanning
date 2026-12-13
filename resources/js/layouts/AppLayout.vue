<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const links = computed(() => [
    { href: '/', label: 'Scan', active: page.component === 'Scan' },
    { href: '/history', label: 'History', active: page.component === 'History' },
    ...(page.props.isAdmin ? [{ href: '/admin', label: 'Admin', active: page.component === 'Admin' }] : []),
]);
</script>

<template>
    <header class="topbar">
        <strong>Pallet label check</strong>
        <nav aria-label="Main">
            <Link v-for="l in links" :key="l.href" :href="l.href" :class="{ active: l.active }"
                :aria-current="l.active ? 'page' : undefined">{{ l.label }}</Link>
        </nav>
        <span class="station">Station <span class="measured">{{ page.props.station }}</span></span>
    </header>
    <main class="wrap">
        <slot />
    </main>
</template>
