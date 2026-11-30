<script setup>
import { ref, nextTick, onUnmounted } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import axios from 'axios';
import HomeLayout from '@/Layouts/HomeLayout.vue';
import PublicContainer from '@/Components/Marketing/PublicContainer.vue';
import HomeDemoVideo from '@/Components/Marketing/HomeDemoVideo.vue';
import AppNotice from '@/Components/Product/AppNotice.vue';
import '../../../css/contact.css';
import '../../../css/live-demo.css';
const props = defineProps({ seo: Object, pending: Object, receipt: Object });
const emptyDetails = () => ({ name: '', email: '', business: '', availability: '', message: '', website: '' });
const details = ref(props.pending?.details || emptyDetails());
const stage = ref(props.receipt ? 'done' : props.pending ? 'code' : 'details'), busy = ref(false), error = ref(props.pending?.expired ? 'Request a new code below to finish verifying your email. Your details are saved.' : ''), errors = ref({}), digits = ref(['','','','','','']), boxes = ref([]), remaining = ref(0), receipt = ref(props.receipt || null), restart = ref(!!props.pending?.expired);
let timer;
function cooldown(seconds) { clearInterval(timer); const end = Date.now() + seconds * 1000; const tick = () => { remaining.value = Math.max(0, Math.ceil((end - Date.now()) / 1000)); if (!remaining.value) clearInterval(timer); }; tick(); timer = setInterval(tick, 1000); }
if (typeof window !== 'undefined' && props.pending?.retry_after) cooldown(props.pending.retry_after);
onUnmounted(() => clearInterval(timer));
function failure(e) { errors.value = e.response?.data?.errors || {}; error.value = Object.keys(errors.value).length ? 'Please check the highlighted details below.' : e.response?.status === 419 ? 'Your session expired. Reload this page, then request a new code. Keep a copy of your details first.' : e.response?.data?.message || 'We couldn’t connect. Your details are still here. Please try again.'; const wait = e.response?.data?.retry_after || Number(e.response?.headers?.['retry-after']); if (wait) cooldown(wait); if (e.response?.status === 429 && !e.response?.data?.retry_after) error.value = 'Please wait a moment before trying again. Your details are still here.'; }
async function send() {
    if (busy.value || remaining.value) return;
    busy.value = true; error.value = ''; errors.value = {};
    try { const { data } = await axios.post(route('marketing.live-demo.send'), details.value); if (data.verified) { receipt.value = data; stage.value = 'done'; } else { stage.value = 'code'; digits.value = ['','','','','','']; restart.value = false; cooldown(data.retry_after); await nextTick(); boxes.value[0]?.focus(); } }
    catch(e) { failure(e); await nextTick(); document.querySelector('[aria-invalid="true"]')?.focus(); }
    finally { busy.value = false; await nextTick(); if (stage.value === 'code' && !restart.value) boxes.value[0]?.focus(); }
}
async function verify() {
    if (busy.value || restart.value || digits.value.join('').length !== 6) return;
    busy.value = true; error.value = '';
    try { const { data } = await axios.post(route('marketing.live-demo.verify'), { code: digits.value.join('') }); receipt.value = data; stage.value = 'done'; await nextTick(); document.getElementById('demo-result')?.focus(); }
    catch(e) { failure(e); restart.value = !!e.response?.data?.restart; digits.value = ['','','','','','']; await nextTick(); boxes.value[0]?.focus(); }
    finally { busy.value = false; await nextTick(); if (stage.value === 'code' && !restart.value) boxes.value[0]?.focus(); }
}
async function resetForm() {
    if (busy.value) return;
    busy.value = true;
    try {
        const { data } = await axios.post(route('marketing.live-demo.reset'));
        details.value = emptyDetails(); digits.value = ['', '', '', '', '', ''];
        errors.value = {}; error.value = ''; receipt.value = null; restart.value = false;
        cooldown(data.retry_after || 0); stage.value = 'details';
        await nextTick(); document.getElementById('demo-name')?.focus();
    } catch (e) { failure(e); }
    finally { busy.value = false; }
}
function input(event, index) { const value = event.target.value.replace(/\D/g, ''); if (value.length > 1) { fill(value, index); return; } digits.value[index] = value; event.target.value = value; if(value && index < 5) boxes.value[index+1]?.focus(); verify(); }
function fill(value, index = 0) { const clean = value.replace(/\D/g, '').slice(0,6); if (!clean || busy.value || restart.value) return; const start = clean.length === 6 ? 0 : index; const updated = [...digits.value]; Array.from(clean).forEach((digit, offset) => { if(start + offset < 6) updated[start + offset] = digit; }); digits.value = updated; boxes.value[Math.min(start + clean.length,5)]?.focus(); verify(); }
function key(event, index) { if(event.key === 'Backspace' && !digits.value[index] && index > 0) boxes.value[index-1]?.focus(); if(event.key === 'ArrowLeft' && index > 0) boxes.value[index-1]?.focus(); if(event.key === 'ArrowRight' && index < 5) boxes.value[index+1]?.focus(); }
</script>
<template>
<HomeLayout><Head :title="seo.title" />
<HomeDemoVideo hero :show-live-demo-link="false"><template #primary-action><a href="#demo-result" class="salon-video-live">Book your free live demo <span aria-hidden="true">↗</span></a></template></HomeDemoVideo>
<section class="contact-page live-demo-page demo-request-section"><PublicContainer class="contact-grid">
<div class="demo-request-aside">
<div class="contact-intro demo-request-intro"><p class="cd-eyebrow">A personal live demo</p><h2 class="demo-request-heading">Your workflow.<br>Your questions.</h2><p class="contact-lead">Bring your questions. We’ll explore the bookings, client records and team workflows that matter to your business.</p><div class="demo-promises"><span>No subscription required</span><span>A time agreed with you</span></div></div>
<aside class="demo-session-card" aria-labelledby="demo-session-title">
<figure><img src="/images/marketing/editorial/connected-day.webp" alt="A welcoming consultation space for a personal conversation" width="1200" height="800" loading="lazy"><figcaption>Space for your next chapter.<span>Illustrative scene</span></figcaption></figure>
<div class="demo-session-content"><p class="cd-eyebrow">Made around your business</p><h3 id="demo-session-title">A useful conversation.<br>A clearer next step.</h3>
<ol><li><span>01</span><div><strong>Start with your day</strong><p>Your team, your services, the things you want to simplify.</p></div></li><li><span>02</span><div><strong>Explore what fits</strong><p>See relevant workflows and ask your questions as we go.</p></div></li><li><span>03</span><div><strong>Leave with clarity</strong><p>Talk through pricing and setup, then decide in your own time.</p></div></li></ol></div>
</aside>
</div>
<div id="demo-result" class="contact-card demo-card" tabindex="-1">
<div class="demo-progress" aria-label="Request progress"><span :class="{active:stage==='details'}">01 Your business</span><span :class="{active:stage==='code'}">02 Verify email</span><span :class="{active:stage==='done'}">03 You’re all set</span></div>
<AppNotice v-if="error" title="One more thing" tone="info"><p>{{ error }}</p></AppNotice>
<template v-if="stage==='done'"><div class="demo-success-mark" aria-hidden="true">✓</div><h2>Let’s make it personal.</h2><AppNotice :title="receipt.delayed ? 'Your demo request is saved' : 'Your demo request is sent'" tone="success"><p>Thank you. Our team will email you to agree a time for your free live demo. Your session is not booked until we confirm it together.</p><p v-if="receipt.delayed">Email delivery is delayed. We have your request, so there’s no need to send it again.</p><p class="contact-reference">Reference: {{ receipt.reference }}</p></AppNotice><div class="contact-actions"><Link :href="route('marketing.product-tour')" class="cd-button cd-button-secondary">Explore while you wait <span aria-hidden="true">→</span></Link><button type="button" class="cd-button cd-button-quiet" :disabled="busy" @click="resetForm">Request another demo</button></div></template>
<template v-else>
<form v-if="stage==='details'" @submit.prevent="send" novalidate><h2>See what fits your day.</h2><p class="contact-form-note">Tell us a little about your business. We’ll verify your email, then get in touch to arrange your session.</p>
<div class="contact-fields"><div v-for="field in [{key:'name',label:'Your name',autocomplete:'name'},{key:'email',label:'Work email',autocomplete:'email'},{key:'business',label:'Business name',autocomplete:'organization'}]" :key="field.key" :class="{'contact-message':field.key==='business'}"><label :for="'demo-'+field.key">{{ field.label }} <span>(required)</span></label><input :id="'demo-'+field.key" v-model="details[field.key]" :type="field.key==='email'?'email':'text'" :autocomplete="field.autocomplete" :maxlength="field.key==='email'?254:field.key==='name'?100:160" required :aria-invalid="!!errors[field.key]" :aria-describedby="errors[field.key]?'error-'+field.key:undefined"><p v-if="errors[field.key]" :id="'error-'+field.key" class="contact-error">{{ errors[field.key][0] }}</p></div>
<div class="contact-message"><label for="demo-times">When works for you? <span>(optional)</span></label><input id="demo-times" v-model="details.availability" maxlength="300" placeholder="e.g. Weekday afternoons, Eastern Time (ET)"><p class="contact-form-note">Include your time zone. We’ll agree a time by email.</p></div>
<div class="contact-message"><label for="demo-message">What would you like to explore? <span>(optional)</span></label><textarea id="demo-message" v-model="details.message" rows="3" maxlength="2000" placeholder="Your business type, team size or a question you’d like us to answer."></textarea></div></div>
<div class="contact-trap" aria-hidden="true"><input v-model="details.website" tabindex="-1" autocomplete="off" aria-label="Leave empty"></div>
<p class="contact-form-note">We’ll use your details to arrange your demo. Please leave out client records and private information. <Link :href="route('policy.show')">Privacy policy</Link></p>
<div class="contact-actions"><button type="submit" class="cd-button cd-button-primary" :disabled="busy || remaining>0">{{ busy ? 'Sending your code…' : remaining ? `Send again in ${remaining}s` : 'Continue with email →' }}</button><button type="button" class="cd-button cd-button-quiet" :disabled="busy" @click="resetForm">Clear form</button></div></form>
<form v-else class="demo-verification" @submit.prevent="verify"><p class="cd-eyebrow">A quick check. Then you’re ready.</p><h2>Check your inbox.</h2><p class="contact-form-note">Enter the six-digit code sent to <strong class="demo-email">{{ details.email }}</strong>. It expires in 10 minutes.</p>
<div class="demo-code" role="group" aria-label="Six-digit email verification code" @paste.prevent="fill($event.clipboardData.getData('text'), Number($event.target.dataset.index || 0))"><input v-for="(_,index) in digits" :key="index" :data-index="index" :ref="el=>boxes[index]=el" :value="digits[index]" :aria-label="`Digit ${index+1} of 6`" :autocomplete="index===0?'one-time-code':'off'" inputmode="numeric" pattern="[0-9]*" :disabled="busy || restart" @input="input($event,index)" @keydown="key($event,index)" @focus="$event.target.select()"></div>
<p class="contact-form-note" aria-live="polite">{{busy ? 'Verifying and sending your request…' : 'Your code verifies automatically when all six digits are entered.'}}</p>
<div class="contact-actions"><button class="cd-button cd-button-secondary" type="button" :disabled="busy || remaining>0" @click="send">{{remaining ? `Resend in ${remaining}s` : 'Send a new code'}}</button><button class="cd-button cd-button-quiet" type="button" :disabled="busy" @click="stage='details';error='';errors={}">Change details</button><button type="button" class="cd-button cd-button-quiet" :disabled="busy" @click="resetForm">Clear form</button></div>
<p class="contact-form-note">Can’t find the email? Check your spam folder. Need a hand? <a href="mailto:sales@clipperdesk.com">Contact our team</a>.</p></form>
</template>
</div></PublicContainer></section>

</HomeLayout>
</template>
