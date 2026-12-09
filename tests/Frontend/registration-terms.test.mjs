import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { parse, compileScript } from '@vue/compiler-sfc';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';

const source = readFileSync(new URL('../../resources/js/Components/Marketing/RegistrationTerms.vue', import.meta.url), 'utf8');
const { descriptor } = parse(source);
const compiled = compileScript(descriptor, { id: 'registration-terms-test', inlineTemplate: true });
const code = compiled.content.replace(/from ["']vue["']/g, `from ${JSON.stringify(import.meta.resolve('vue'))}`);
const { default: Terms } = await import(`data:text/javascript;base64,${Buffer.from(code).toString('base64')}`);
const urls = { termsUrl: 'https://clipperdesk.com/terms-of-service', policyUrl: 'https://clipperdesk.com/privacy-policy' };

async function render(translator) {
    const app = createSSRApp(Terms, urls);
    app.config.globalProperties.$t = translator;
    return renderToString(app);
}

test('a missing or still-loading translation exposes readable terms and both real links', async () => {
    const html = await render(key => key);
    assert.ok(html.includes('I agree to the'));
    for (const url of Object.values(urls)) assert.ok(html.includes(`href="${url}"`));
    assert.ok(html.includes('Terms of Service') && html.includes('Privacy Policy'));
    assert.ok(!html.includes('checkbox.terms'));
    assert.ok(!html.includes('<input') && !html.includes('checked'));
});

test('the loaded translation retains its sentence order and receives the configured links', async () => {
    const html = await render((key, values) => {
        assert.equal(key, 'checkbox.terms');
        assert.deepEqual(values, { terms: urls.termsUrl, policy: urls.policyUrl });
        return `<a href="${values.policy}">Privacy first</a>, then <a href="${values.terms}">Terms</a>`;
    });
    assert.ok(html.indexOf('Privacy first') < html.indexOf('>Terms</a>'));
    assert.equal((html.match(/<a /g) || []).length, 2);
    assert.ok(!html.includes('I agree to the'));
});
