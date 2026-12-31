import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from '@playwright/test';

test('the calendar tooltip preserves record text on mount and update', async () => {
    const root = new URL('../../packages/Webkul/Admin/', import.meta.url);
    const blade = await readFile(new URL('src/Resources/views/activities/index.blade.php', root), 'utf8');
    const binding = blade.match(/class="vuecal__event-content"[^>]*?v-tooltip="([^"]+)"/s)?.[1];
    assert.ok(binding, 'expected the calendar event tooltip binding');

    const directive = await readFile(new URL('src/Resources/assets/js/directives/tooltip.js', root), 'utf8');
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage();
        await page.setContent(`<div id="app"><div v-tooltip="${binding}"></div></div>`);
        await page.addScriptTag({ path: new URL('node_modules/vue/dist/vue.global.js', root).pathname });
        await page.evaluate(async (source) => {
            const { default: tooltip } = await import(URL.createObjectURL(new Blob([source], { type: 'text/javascript' })));
            const event = { title: '<b>Meeting</b>', description: 'Sales & support', start: '10:00', end: '11:00' };
            const app = window.Vue.createApp({ data: () => ({ event }), methods: { formatTime: (time) => time } });
            app.directive('tooltip', tooltip);
            window.calendarFixture = app.mount('#app');
        }, directive);

        const inner = page.locator('.tooltip-inner');
        assert.equal(await inner.textContent(), '<b>Meeting</b> · 10:00 - 11:00 · Sales & support');
        await page.evaluate(async () => {
            window.calendarFixture.event.description = '<i>Updated</i>';
            await window.Vue.nextTick();
        });
        assert.equal(await inner.textContent(), '<b>Meeting</b> · 10:00 - 11:00 · <i>Updated</i>');
        assert.equal(await inner.locator('*').count(), 0);
    } finally {
        await browser.close();
    }
});
