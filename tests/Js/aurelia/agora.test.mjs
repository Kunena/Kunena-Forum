/**
 * The script of Agora (src/site/template/agora/assets/js/agora.js) and the cards of the inbox (src/plugins/plg_kunena_inbox/tmpl/toast.js).
 * Run: npm run test:js
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { Event } from '../support/dom.mjs';
import { openPage, settle } from '../support/page.mjs';

/* ---- agora.js ---- */

const agora = (more = {}) => {
	const page = openPage(`<div id="kunena" class="layout agora" data-agora-scheme="auto"><div class="agora-navbar-end"><div class="klogout"><button class="dropdown-toggle"></button></div></div>
		<nav class="agora-tabbar"><a id="tab" href="/">x</a></nav></div><div class="tooltip"></div>`, more).run('src/site/template/agora/assets/js/agora.js').loaded();

	page.scroll = async (y) => {
		page.window.scrollY = y;
		page.fire(page.window, 'scroll');
		await page.wait(0);

		return page.find('.agora-tabbar').classList.contains('is-folded');
	};

	return page;
};

test('agora: the tab bar folds on the way down, opens on the way up, near the top and for the keyboard', async () => {
	const page = agora();

	assert.equal(await page.scroll(60), false);
	assert.equal(await page.scroll(300), true);
	assert.equal(await page.scroll(296), true, 'a small movement changes nothing');
	assert.equal(await page.scroll(250), false);
	assert.equal(await page.scroll(600), true);
	page.byId('tab').focus();
	assert.equal(page.find('.agora-tabbar').classList.contains('is-folded'), false);
	assert.equal(await page.scroll(700), true);
	assert.equal(page.find('.klogout').classList.contains('is-folded'), true);
	assert.equal(await page.scroll(20), false);
});

test('agora: the tab bar does not fold under an open menu', async () => {
	const page = agora();

	page.find('.dropdown-toggle').classList.add('show');
	assert.equal(await page.scroll(300), false);
});

test('agora: the scheme of the page, also for the pop-ups at its end', () => {
	const page = agora({ globals: { kunenaAgoraTheme: () => 'dark' } });

	assert.equal(page.byId('kunena').dataset.bsTheme, 'dark');
	assert.equal(page.find('.tooltip').dataset.bsTheme, 'dark');
});

/* ---- toast.js ---- */

const message = (id, more = {}) => ({ id, type: 'message', from: 'Anna', subject: `Subject ${id}`, text: '<b>text</b>', open: `/m${id}`, ...more });

const inbox = (answers, { latest = 5, unread = 0, ...more } = {}) => {
	const page = openPage('<span data-kunena-inbox-unread></span><span data-kunena-inbox-label data-label-some="%d new" data-label-none="none"></span>', {
		server: () => {
			const answer = answers.shift() ?? {};

			return answer instanceof Error ? answer : { success: true, data: { items: [], latest, unread, ...answer } };
		},
		options: { 'plg_kunena_inbox.toast': { ajax: '/inbox?x=1', interval: 30000, user: 4, latest, unread, inbox: '/inbox', strings: { message: 'From %s', more: '%d more' } } },
		...more,
	});

	page.window.fetch = page.window.fetch.bind(null);
	page.document.title = more.title ?? 'Forum';
	page.document.hidden = more.hidden ?? false;
	page.cards = () => page.all('.kinbox-toast:not(.is-leaving)');

	return page.run('src/plugins/plg_kunena_inbox/tmpl/toast.js');
};

test('inbox: a new message comes as a card, as text, and the number goes to the title and the menu', async () => {
	const page = inbox([{ items: [message(6)], latest: 6, unread: 2 }]);

	assert.equal(page.document.title, 'Forum');
	await page.wait(1000);
	assert.equal(page.requests[0].query.after, '5');
	assert.deepEqual(page.texts('.kinbox-toast strong'), ['From Anna']);
	assert.deepEqual(page.texts('.kinbox-toast__text'), ['<b>text</b>']);
	assert.equal(page.document.title, '(2) Forum');
	assert.deepEqual(page.texts('[data-kunena-inbox-label]'), ['2 new']);
	await page.wait(30000);
	assert.equal(page.requests[1].query.after, '6');
});

test('inbox: a poll with the same number leaves the title as it is (the number of the new replies)', async () => {
	const page = inbox([{ unread: 0 }, { unread: 1 }]);

	page.document.title = '(4) Forum';
	await page.wait(1000);
	assert.equal(page.document.title, '(4) Forum');
	await page.wait(30000);
	assert.equal(page.document.title, '(1) Forum');
});

test('inbox: a number in the subject stays in the title', async () => {
	const page = inbox([{ unread: 2 }], { title: '(2024) Report' });

	await page.wait(1000);
	assert.equal(page.document.title, '(2) (2024) Report');
});

test('inbox: many messages are two cards and the number of the others', async () => {
	const page = inbox([{ items: [6, 7, 8, 9, 10].map((id) => message(id)), latest: 10 }]);

	await page.wait(1000);
	assert.deepEqual(page.cards().map((card) => card.querySelector('strong').textContent), ['From Anna', 'From Anna', '3 more']);
	assert.deepEqual(page.texts('.kinbox-toast__subject'), ['Subject 9', 'Subject 10']);
});

test('inbox: the number of the others counts the messages which the answer leaves out', async () => {
	const page = inbox([{ items: [16, 17, 18, 19, 20].map((id) => message(id)), latest: 20, new: 15 }]);

	await page.wait(1000);
	assert.deepEqual(page.cards().map((card) => card.querySelector('strong').textContent), ['From Anna', 'From Anna', '13 more']);
});

test('inbox: what another tab showed is not shown again', async () => {
	const page = inbox([{ items: [message(6), message(7)], latest: 7 }], { stored: { 'kunena.inbox.seen.4': '6' } });

	await page.wait(1000);
	assert.deepEqual(page.texts('.kinbox-toast__subject'), ['Subject 7']);
});

test('inbox: the whole card opens the message, its close button does not', async () => {
	const page = inbox([{ items: [message(6)], latest: 6 }]);

	await page.wait(1000);
	page.find('.kinbox-toast strong').click();
	assert.deepEqual(page.location.visited, ['http://localhost/m6']);
	page.find('.kinbox-toast__close').click();
	assert.equal(page.location.visited.length, 1);
	await page.wait(250);
	assert.equal(page.all('.kinbox-toast').length, 0);
});

test('inbox: a card goes by itself, never while the pointer or the keyboard is on it', async () => {
	const page = inbox([{ items: [message(6)], latest: 6 }]);

	await page.wait(1000);

	const card = page.find('.kinbox-toast');
	const link = page.find('.kinbox-toast__link');

	page.fire(card, 'mouseenter');
	link.focus();
	await page.wait(20000);
	assert.equal(page.cards().length, 1);
	link.blur();
	await page.wait(20000);
	assert.equal(page.cards().length, 1, 'the pointer is still on it');
	link.focus();
	page.fire(card, 'mouseleave');
	await page.wait(20000);
	assert.equal(page.cards().length, 1, 'the focus is still on it');
	link.blur();
	await page.wait(9250);
	assert.equal(page.all('.kinbox-toast').length, 0);
});

/** A page with this time of the option "Hide after", at its first poll. */
const hiddenAfter = async (hideAfter, answers = [{ items: [message(6)], latest: 6 }]) => {
	const page = inbox(answers, {
		options: { 'plg_kunena_inbox.toast': { ajax: '/inbox?x=1', interval: 30000, hideAfter, user: 4, latest: 5, unread: 0, inbox: '/inbox', strings: { message: 'From %s', more: '%d more' } } },
	});

	await page.wait(1000);

	return page;
};

test('inbox: without a valid time a card goes after 9 seconds', async () => {
	for (const value of [undefined, null, '', 'x', -5]) {
		const page = await hiddenAfter(value);

		await page.wait(8999);
		assert.equal(page.cards().length, 1, String(value));
		await page.wait(251);
		assert.equal(page.all('.kinbox-toast').length, 0, String(value));
	}
});

test('inbox: a card goes after the time of the option', async () => {
	const page = await hiddenAfter(20000);

	await page.wait(15000);
	assert.equal(page.cards().length, 1);
	await page.wait(5250);
	assert.equal(page.all('.kinbox-toast').length, 0);
});

test('inbox: with 0 a card stays until it is closed', async () => {
	for (const value of [0, '0']) {
		const page = await hiddenAfter(value);
		const card = page.find('.kinbox-toast');

		await page.wait(600000);
		assert.equal(page.cards().length, 1);
		page.fire(card, 'mouseenter');
		page.fire(card, 'mouseleave');
		page.find('.kinbox-toast__link').focus();
		page.find('.kinbox-toast__link').blur();
		await page.wait(600000);
		assert.equal(page.cards().length, 1);
		page.find('.kinbox-toast__close').click();
		await page.wait(250);
		assert.equal(card.isConnected, false);
	}
});

test('inbox: with 0 the number of the others stays too, and the oldest cards still go above three', async () => {
	const answers = [{ items: [6, 7, 8, 9].map((id) => message(id)), latest: 9 }];
	const page = await hiddenAfter(0, answers);
	const titles = () => page.cards().map((card) => card.querySelector('.kinbox-toast__subject')?.textContent ?? card.querySelector('strong').textContent);

	await page.wait(600000);
	assert.deepEqual(titles(), ['Subject 8', 'Subject 9', '2 more']);
	answers.push({ items: [message(10), message(11)], latest: 11 });
	await page.wait(30250);
	assert.deepEqual(titles(), ['2 more', 'Subject 10', 'Subject 11']);
	assert.equal(page.all('.kinbox-toast').length, 3);
});

test('inbox: a notification opens its page, and the inbox page tells the number itself', async () => {
	const page = inbox([{ items: [{ id: 6, type: 'reply', text: 'A reply', url: '/topic' }], latest: 6, unread: 1 }]);

	await page.wait(1000);
	assert.equal(page.find('.kinbox-toast__link').href, 'http://localhost/topic');
	assert.equal(page.find('[data-kunena-inbox-unread]').hidden, false);
	page.document.dispatchEvent(new Event('kunena-inbox:unread', { detail: { unread: 0 } }));
	assert.equal(page.document.title, 'Forum');
	assert.equal(page.find('[data-kunena-inbox-unread]').hidden, true);
	assert.deepEqual(page.texts('[data-kunena-inbox-label]'), ['none']);
});

test('inbox: errors are asked again less often, a tab in the background not at all', async () => {
	const page = inbox([new Error('offline'), new Error('offline')]);

	await page.wait(1000);
	await page.wait(59000);
	assert.equal(page.requests.length, 1);
	await page.wait(1000);
	assert.equal(page.requests.length, 2);
	page.hide(true);
	await page.wait(600000);
	assert.equal(page.requests.length, 2);
	page.hide(false);
	await page.wait(1000);
	await settle();
	assert.equal(page.requests.length, 3);
});

/* The position: the last entry which this browser knows. */

const SEEN = 'kunena.inbox.seen.4';
const position = (page) => page.localStorage.values()[SEEN];
const asked = (page) => page.requests.map((request) => request.query.after);

test('inbox: a message which arrived before the page was opened gets its card there, and only there', async () => {
	const page = inbox([{ items: [message(6)], latest: 6 }], { latest: 6, stored: { [SEEN]: '5' } });

	assert.equal(position(page), '5', 'the load leaves the position');
	await page.wait(1000);
	assert.deepEqual(asked(page), ['5']);
	assert.deepEqual(page.texts('.kinbox-toast__subject'), ['Subject 6']);
	assert.equal(position(page), '6');

	const next = inbox([], { latest: 6, stored: page.localStorage.values() });

	await next.wait(1000);
	assert.deepEqual(asked(next), ['6']);
	assert.equal(next.cards().length, 0);
});

test('inbox: the first page in a browser takes the newest entry as known', async () => {
	const page = inbox([]);

	assert.equal(position(page), '5');
	await page.wait(1000);
	assert.deepEqual(asked(page), ['5']);
	assert.equal(page.cards().length, 0);
});

test('inbox: the very first message of a user gets its card on the next page', async () => {
	const page = inbox([], { latest: 0 });

	assert.equal(position(page), '0');

	const next = inbox([{ items: [message(1)], latest: 1 }], { latest: 1, stored: page.localStorage.values() });

	await next.wait(1000);
	assert.deepEqual(asked(next), ['0']);
	assert.deepEqual(next.texts('.kinbox-toast__subject'), ['Subject 1']);
});

test('inbox: the first check comes a second after the load, the next one after the interval', async () => {
	const page = inbox([]);

	await page.wait(999);
	assert.equal(page.requests.length, 0);
	await page.wait(1);
	assert.equal(page.requests.length, 1);
	await page.wait(29999);
	assert.equal(page.requests.length, 1);
	await page.wait(1);
	assert.equal(page.requests.length, 2);
});

test('inbox: a page which is loaded in a hidden tab asks when it is shown', async () => {
	const page = inbox([{ items: [message(6)], latest: 6 }], { latest: 6, stored: { [SEEN]: '5' }, hidden: true });

	await page.wait(600000);
	assert.equal(page.requests.length, 0);
	page.hide(false);
	await page.wait(999);
	assert.equal(page.requests.length, 0);
	await page.wait(1);
	assert.equal(page.requests.length, 1);
	assert.deepEqual(page.texts('.kinbox-toast__subject'), ['Subject 6']);
});

test('inbox: with a blocked storage the page keeps the position itself', async () => {
	const page = inbox([{ items: [message(6)], latest: 6 }, { items: [message(6)], latest: 6 }], { blocked: true });

	await page.wait(1000);
	assert.equal(page.cards().length, 1);
	// The first card closes by itself before the next check.
	await page.wait(29999);
	assert.equal(page.cards().length, 0);
	await page.wait(1);
	assert.deepEqual(asked(page), ['5', '6']);
	assert.equal(page.cards().length, 0);
});

test('inbox: a failed check leaves the position, the next one shows the message', async () => {
	const page = inbox([new Error('offline'), { items: [message(6)], latest: 6 }], { latest: 6, stored: { [SEEN]: '5' } });

	await page.wait(1000);
	assert.equal(position(page), '5');
	await page.wait(60000);
	assert.deepEqual(asked(page), ['5', '5']);
	assert.deepEqual(page.texts('.kinbox-toast__subject'), ['Subject 6']);
	assert.equal(position(page), '6');
});

test('inbox: a message which was read meanwhile gives no card and raises the position', async () => {
	const page = inbox([{ latest: 6 }], { latest: 6, stored: { [SEEN]: '5' } });

	await page.wait(1000);
	assert.equal(page.cards().length, 0);
	assert.equal(position(page), '6');
});

test('inbox: the position which another tab raised counts at the next check, a lower one does not', async () => {
	const page = inbox([{}, { items: [message(7), message(8)], latest: 8 }, { latest: 8 }]);

	await page.wait(1000);
	page.localStorage.setItem(SEEN, '7');
	await page.wait(30000);
	assert.deepEqual(asked(page), ['5', '7']);
	assert.deepEqual(page.texts('.kinbox-toast__subject'), ['Subject 8']);
	page.localStorage.setItem(SEEN, '2');
	await page.wait(30000);
	assert.deepEqual(asked(page), ['5', '7', '8']);
	assert.equal(position(page), '8');
});
