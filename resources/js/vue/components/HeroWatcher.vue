<template></template>
<script setup lang="ts">
import {HeroState, PurchaseResult, useHeroNotifications} from "../../composables/useHeroNotifications";

const props = defineProps<{
    heroId: number
}>();
const emits = defineEmits<{
    stateChanged: [state: HeroState],
    purchased: [result: PurchaseResult, keep: boolean]
}>();

useHeroNotifications(props.heroId, {
    onState: state => emits('stateChanged', state),
    onPurchase: (result, keep) => emits('purchased', result, keep),
});
</script>
