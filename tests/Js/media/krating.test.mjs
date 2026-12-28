/** The stars of a topic (src/media/kunena/core/js/krating.js). Run: npm run test:js */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { openPage, settle } from '../support/page.mjs';

const open = async (server = () => ({ success: true, data: 3 })) => {
	const page = openPage(`<div id="system-message-container"></div><div id="krating"></div><input id="krating_url" value="/load?x=1"><input id="krating_submit_url" value="/rate?x=1">
		<input id="krating-catid" value="4"><input id="topic_id" value="9">`, { server }).run('src/media/kunena/core/js/krating.js');

	await settle();
	page.stars = page.all('#krating li');
	page.lit = () => page.stars.filter((star) => star.classList.contains('is-active')).length;

	return page;
};

test('the stars show the rating of the topic, and the keyboard reaches its star', async () => {
	const page = await open();

	assert.deepEqual(page.requests[0].query, { x: '1', topic_id: '9' });
	assert.equal(page.lit(), 3);
	assert.deepEqual(page.stars.map((star) => star.getAttribute('aria-checked')), ['false', 'false', 'true', 'false', 'false']);
	assert.deepEqual(page.stars.map((star) => star.tabIndex), [-1, -1, 0, -1, -1]);
	assert.equal(page.stars[1].getAttribute('aria-label'), '2 of 5');
});

test('without a rating the first star is reached; a rating out of range is the nearest one', async () => {
	assert.deepEqual((await open(() => 500)).stars.map((star) => star.tabIndex), [0, -1, -1, -1, -1]);
	assert.equal((await open(() => ({ success: true, data: 99 }))).lit(), 5);
});

test('a click rates the topic and tells it', async () => {
	const page = await open((request) => (request.path === '/rate' ? { success: true, message: 'Thanks' } : 0));

	await page.stars[3].click();
	await settle();
	assert.deepEqual(page.requests[1].query, { x: '1', starid: '4', catid: '4' });
	assert.equal(page.lit(), 4);
	assert.match(page.find('.alert-success').textContent, /Thanks/);
});

test('a refused rating goes back to the rating of the topic', async () => {
	for (const [answer, message] of [[{ success: false, message: '<b>Own topic</b>' }, '<b>Own topic</b>'], [{ success: false }, 'You need to be logged in to rate topic'], [new Error('offline'), 'offline']]) {
		const page = await open((request) => (request.path === '/rate' ? answer : { success: true, data: 2 }));

		await page.stars[4].click();
		await settle();
		assert.equal(page.lit(), 2);
		assert.ok(page.find('.alert-danger').textContent.includes(message));
	}
});

test('the pointer shows a rating and puts it back', async () => {
	const page = await open();

	page.fire(page.stars[4], 'mouseenter');
	assert.equal(page.lit(), 5);
	page.fire(page.find('#krating ul'), 'mouseleave');
	assert.equal(page.lit(), 3);
});

test('the arrows move without rating, also from right to left; Space rates', async () => {
	const page = await open();

	page.stars[2].focus();
	page.press(page.document.activeElement, 'ArrowRight');
	assert.equal(page.document.activeElement, page.stars[3]);
	assert.equal(page.lit(), 4);
	page.press(page.document.activeElement, 'End');
	page.press(page.document.activeElement, 'ArrowRight');
	assert.equal(page.document.activeElement, page.stars[4]);
	page.document.documentElement.setAttribute('dir', 'rtl');
	page.press(page.document.activeElement, 'ArrowRight');
	assert.equal(page.document.activeElement, page.stars[3]);
	assert.equal(page.requests.length, 1);
	assert.equal(page.press(page.document.activeElement, ' ').defaultPrevented, true);
	assert.equal(page.requests.at(-1).query.starid, '4');
});

test('Home goes to the first star, and leaving the stars puts the rating back', async () => {
	const page = await open();

	page.stars[2].focus();
	assert.equal(page.press(page.document.activeElement, 'Home').defaultPrevented, true);
	assert.equal(page.document.activeElement, page.stars[0]);
	assert.equal(page.lit(), 1);
	assert.equal(page.press(page.document.activeElement, 'Tab').defaultPrevented, false);
	page.stars[0].blur();
	assert.equal(page.lit(), 3);
});

test('the rating of the topic which comes late does not replace the one just given', async () => {
	for (const loadFirst of [false, true]) {
		const answers = {};
		const page = await open((request) => new Promise((done) => { answers[request.path] = done; }));

		page.stars[4].click();
		await settle();

		for (const path of loadFirst ? ['/load', '/rate'] : ['/rate', '/load']) {
			answers[path](path === '/load' ? { success: true, data: 2 } : { success: true, message: 'Saved' });
			await settle();
		}

		assert.equal(page.lit(), 5, String(loadFirst));
	}
});

test('a refused rating tells the reason of the answer, not only the status', async () => {
	for (const [answer, message] of [[{ status: 403, error: true, message: 'Topic has been locked.' }, 'Topic has been locked.'], [403, '403']]) {
		const page = await open((request) => (request.path === '/rate' ? answer : { success: true, data: 2 }));

		await page.stars[4].click();
		await settle();
		await settle();
		assert.equal(page.lit(), 2);
		assert.ok(page.find('.alert-danger').textContent.includes(message), page.find('.alert-danger').textContent);
	}
});

test('a double click rates once, and a rating can be changed after its answer', async () => {
	const page = await open();

	page.stars[3].click();
	page.stars[3].click();
	await settle();
	await settle();
	assert.equal(page.requests.filter((request) => request.path === '/rate').length, 1);
	page.stars[1].click();
	await settle();
	assert.equal(page.requests.at(-1).query.starid, '2');
});
