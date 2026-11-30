<script setup>
import { nextTick, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { PlayIcon, XMarkIcon } from '@heroicons/vue/24/solid';
import PublicContainer from '@/Components/Marketing/PublicContainer.vue';
import '../../../css/home-demo-video.css';
defineProps({ showLiveDemoLink: { type: Boolean, default: true }, hero: { type: Boolean, default: false } });
const playing = ref(false);
const playButton = ref(null);
const player = ref(null);
async function play() { playing.value = true; await nextTick(); player.value?.focus(); }
async function close() { playing.value = false; await nextTick(); playButton.value?.focus(); }
</script>

<template>
    <section id="quick-demo" class="salon-video" :class="{'demo-video-hero': hero}" aria-labelledby="home-video-title">
        <PublicContainer>
            <div class="salon-video-card">
                <div class="salon-video-copy">
                    <p class="salon-eyebrow">{{ hero ? 'Meet your next working day' : 'A minute inside ClipperDesk' }}</p>
                    <h1 v-if="hero" id="home-video-title">Less juggling.<br><span>More flow.</span></h1>
                    <h2 v-else id="home-video-title">See a smoother day<br>in action.</h2>
                    <p v-if="hero">See ClipperDesk in 60 seconds. Then let’s explore what a smoother day could look like for your business.</p>
                    <p v-else>Take a quick look at bookings, walk-ins and client records. See how the everyday pieces come together before you try it for yourself.</p>
                    <ul aria-label="Demo highlights"><li>Bookings</li><li>Walk-ins</li><li>Client records</li></ul>
                    <slot name="primary-action"><Link v-if="showLiveDemoLink" :href="route('marketing.live-demo')" class="salon-video-live">Book a free live demo <span aria-hidden="true">↗</span></Link></slot>
                    <Link :href="route('marketing.product-tour')" class="salon-video-walkthrough">Explore the walkthrough <span aria-hidden="true">→</span></Link>
                </div>
                <div class="salon-video-media">
                    <div v-if="hero" class="demo-player-label"><span><i aria-hidden="true"></i> A MINUTE INSIDE CLIPPERDESK</span><span>01:00</span></div>
                    <div class="salon-video-frame">
                        <template v-if="playing">
                            <iframe ref="player" src="https://www.youtube-nocookie.com/embed/yMZHGiVnx48?autoplay=1&rel=0" title="ClipperDesk demo: bookings, walk-ins and client records" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen tabindex="0"></iframe>
                        </template>
                        <button v-else ref="playButton" type="button" class="salon-video-play" aria-label="Play the 60-second ClipperDesk demo on this page" @click="play">
                            <img src="/images/marketing/homepage/demo-video.webp" width="480" height="360" alt="" :loading="hero ? 'eager' : 'lazy'" decoding="async">
                            <span class="salon-video-play-content"><span class="salon-video-play-icon"><PlayIcon aria-hidden="true" /></span><strong>Watch the quick demo</strong><span>60 seconds · Real product, sample data</span></span>
                        </button>
                    </div>
                    <div v-if="playing" class="salon-video-controls"><button type="button" @click="close"><XMarkIcon aria-hidden="true" /> Close video</button></div>
                </div>
            </div>
            <div v-if="hero" class="demo-hero-foot"><p><strong>A quick look. A personal conversation.</strong> Your next step is yours.</p><a href="#demo-result">Free live demo <span aria-hidden="true">↘</span></a></div>
        </PublicContainer>
    </section>
</template>
