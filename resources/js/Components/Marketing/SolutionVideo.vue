<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { PlayIcon } from '@heroicons/vue/24/solid';
import AppNotice from '@/Components/Product/AppNotice.vue';
import '../../../css/solution-video.css';
import '../../../css/home-demo-video.css';

defineProps({ video: { type: Object, required: true } });
const player = ref(null);
const enhanced = ref(false);
const started = ref(false);
const failed = ref(false);
const starting = ref(false);
let disposed = false;
function fail() {
    if (disposed) return;
    failed.value = true;
    starting.value = false;
}

async function play() {
    if (starting.value || failed.value) return;
    starting.value = true;
    try {
        await player.value.play();
        if (!disposed) player.value?.focus();
    } catch (error) {
        if (!disposed && error.name !== 'AbortError') fail();
    } finally {
        if (!disposed) starting.value = false;
    }
}
onMounted(() => { enhanced.value = true; });
onBeforeUnmount(() => {
    disposed = true;
    player.value?.pause();
});
</script>

<template>
    <div :id="video.id" class="solution-video">
                    <div class="solution-video-frame salon-video-frame">
                        <video v-show="!failed" ref="player" controls playsinline preload="none" :poster="video.poster" :width="video.width" :height="video.height" tabindex="0" :aria-label="`ClipperDesk ${video.audience} tour: ${video.title}`" :aria-describedby="`${video.id}-description`" @play="started = true" @error="fail">
                            <source :src="video.src" type="video/mp4" @error="fail">
                            Explore the sample day below if your browser cannot play this video.
                        </video>
                        <img v-if="failed" :src="video.poster" :width="video.width" :height="video.height" :alt="video.title">
                        <button v-if="enhanced && !started && !failed" type="button" class="salon-video-play" :disabled="starting" :aria-label="`Play the ClipperDesk ${video.audience} video`" @click="play">
                            <img :src="video.poster" :width="video.width" :height="video.height" alt="" decoding="async">
                            <span class="salon-video-play-content"><span class="salon-video-play-icon"><PlayIcon aria-hidden="true" /></span><strong>{{ starting ? 'Opening video…' : 'Watch how it works' }}</strong><span>{{ video.preview_line }}</span></span>
                        </button>
                    </div>
                    <p :id="`${video.id}-description`" class="solution-video-caption">Sound on or follow the captions. Illustrated visits with AI narration.</p>
            <AppNotice v-if="failed" class="solution-video-notice" tone="info" title="The video couldn’t play" description="Try the sample below to see how services fit around bookings.">
                <template #actions><a href="#sample-timing" class="cd-button cd-button-secondary">Try a sample day</a></template>
            </AppNotice>
    </div>
</template>
