/**
 * The script of the inbox (src/plugins/plg_kunena_inbox/tmpl/inbox.php): its functions, taken out of the page. Run: npm run test:js
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const code = readFileSync(new URL('../../../src/plugins/plg_kunena_inbox/tmpl/inbox.php', import.meta.url), 'utf8').replace(/\r/g, '');

/** A function of the script: its code goes to the line with the brace of its own depth. */
const source = (name) => code.match(new RegExp(`^    function ${name}\\([\\s\\S]*?^    }$`, 'm'))[0];
const html = new Function(`${source('esc')}\n${source('html')}\nreturn html;`)();

test('a link in a message ends before the signs of the sentence', () => {
	const cases = {
		'See https://example.com/page.': ['https://example.com/page', '.'],
		'(https://example.com/page), yes': ['https://example.com/page', '), yes'],
		'"https://example.com/page"': ['https://example.com/page', '&quot;'],
		'<https://example.com/page>': ['https://example.com/page', '&gt;'],
		'https://en.wikipedia.org/wiki/Joomla_(CMS)': ['https://en.wikipedia.org/wiki/Joomla_(CMS)', ''],
		'https://example.com/?a=1&b=2!': ['https://example.com/?a=1&amp;b=2', '!'],
	};

	for (const [text, [address, after]] of Object.entries(cases)) {
		assert.ok(html(text).endsWith(`href="${address}">${address}</a>${after}`), `${text}: ${html(text)}`);
	}
});

test('an answer leaves the new message which is not sent yet', () => {
	assert.doesNotMatch(source('send'), /kinbox-body/);
});

test('a new message which is sent is emptied and the list is shown, also without the field for files', () => {
	const fields = { 'kinbox-to': { value: 'a' }, 'kinbox-subject': { value: 'b' }, 'kinbox-body': { value: 'c' } };
	const shown = [];
	const names = ['document', 'send', 'recipientId', 'show', 'setFilter', 'load'];
	const sendNew = new Function(...names, `${source('sendNew')}\nreturn sendNew;`)(
		{ getElementById: (id) => fields[id] ?? null }, () => ({ then: (done) => done(true) }), () => 0, (view) => shown.push(view), (filter) => shown.push(filter), () => {},
	);

	sendNew(null);
	assert.deepEqual([fields['kinbox-subject'].value, fields['kinbox-body'].value, shown], ['', '', ['list', 'sent']]);
});

test('a new entry leaves the list alone while messages are ticked', () => {
	const ticked = code.match(/'kunena-inbox:new', function \(\) \{([\s\S]*?)\n {4}\}\);/)[1];
	const loads = (selected) => {
		let count = 0;

		new Function('state', 'load', ticked)({ start: 20, selected }, () => { count += 1; });

		return count;
	};

	assert.equal(loads({}), 1);
	assert.equal(loads({ m5: false }), 1);
	assert.equal(loads({ m5: true }), 0);
});

test('a reply is sent once, however often the keys are pressed', async () => {
	const answers = [];
	const fields = { replybody: { value: 'Hello' }, replyfiles: null };
	const names = ['call', 'notice', 'fail', 'el', 'state', 'openItem', 'load', 'panes'];
	const sendReply = new Function(...names, `${source('send')}\n${source('sendReply')}\nreturn sendReply;`)(
		() => new Promise((done) => { answers.push(done); }), () => {}, () => {}, (name) => fields[name], { reply: 1, drafts: {}, sending: {} }, () => {}, () => {}, { dataset: {} },
	);
	const button = { disabled: false };

	sendReply(button);
	sendReply(button);
	assert.equal(answers.length, 1);
	answers[0]({ message: 'Sent' });
	await new Promise((done) => { setTimeout(done, 5); });
	assert.equal(button.disabled, false);
	assert.equal(fields.replybody.value, '');
});

test('a message is sent only when the answer says so: another answer leaves the text', async () => {
	const errors = [];
	const send = (answer) => new Function('call', 'notice', 'fail', 'S', 'FormData', `${source('send')}\nreturn send;`)(
		() => Promise.resolve(answer), () => {}, (error) => errors.push(error.message), { error: 'Wrong' }, FormData,
	)({ body: 'Hello' }, null, null);

	assert.equal(await send({ total: 0, items: [], unread: 0 }), false);
	assert.deepEqual(errors, ['Wrong']);
	assert.equal(await send({ message: 'Sent' }), true);
});

test('only the answer to the last request fills the list', async () => {
	const answers = [];
	const state = { filter: 'message', start: 0 };
	const rows = [];
	const parts = {
		list: { set innerHTML(text) { rows.length = 0; rows.push(text); }, querySelector: (selector) => {
			const id = selector.match(/data-id="(\d+)"/);

			return id ? rows.join('').includes(`[${id[1]}]`) || null : { insertAdjacentHTML: (where, text) => rows.push(text) };
		} },
		more: { classList: { toggle() {} } },
	};
	const names = ['call', 'state', 'el', 'esc', 'S', 'row', 'updateSelection', 'badge', 'fail'];
	const load = new Function(...names, `${source('load')}\nreturn load;`)(
		(task, data) => new Promise((done) => { answers.push({ data, done }); }), state, (name) => parts[name], String, {}, (item) => `[${item.id}]`, () => {}, () => {}, (error) => { throw error; },
	);
	const answer = (index, ...ids) => { answers[index].done({ items: ids.map((id) => ({ id })), total: 9, unread: 0 }); return new Promise((done) => { setTimeout(done, 5); }); };

	// Another filter, whose answer comes first.
	load(false);
	state.filter = 'sent';
	load(false);
	await answer(1, 1, 2);
	await answer(0, 11, 12);
	assert.deepEqual([rows.join(''), state.start], ['<ul class="kinbox-rows">[1][2]</ul>', 2]);

	// Two clicks on "Older".
	load(true);
	load(true);
	await answer(2, 3, 4);
	await answer(3, 3, 4);
	assert.deepEqual([rows.join(''), state.start], ['<ul class="kinbox-rows">[1][2]</ul>[3][4]', 4]);

	// A new message came: the last entry of the list is the first of the next ones.
	load(true);
	await answer(4, 4, 5);
	assert.equal(rows.join(''), '<ul class="kinbox-rows">[1][2]</ul>[3][4][5]');
});

test('the messages of an opened conversation are all read in the list', async () => {
	const unread = new Set(['4', '5', '6']);
	const root = { dataset: {}, querySelector: (selector) => ({ classList: { remove: () => unread.delete(selector.match(/data-id="(\d+)"/)[1]) } }) };
	const names = ['call', 'badge', 'root', 'el', 'state', 'esc', 'S', 'I', 'avatar', 'message', 'format', 'show', 'markActive', 'fail'];
	const openItem = new Function(...names, `${source('openItem')}\nreturn openItem;`)(
		async () => ({ unread: 0, items: [{ id: 4, type: 'message' }, { id: 5, type: 'message' }] }), () => {}, root, () => ({}), { opening: 0, drafts: {} }, String, {}, {}, () => '', () => '', () => '', () => {}, () => {}, (error) => { throw error; },
	);

	openItem(5, 'message', '');
	await new Promise((done) => { setTimeout(done, 5); });
	assert.deepEqual([...unread], ['6']);
});

/** The inbox with two conversations (their number is the one of their only message); the answers come when the test gives them. */
const conversations = () => {
	const state = { reply: 0, open: 0, opening: 0, thread: 0, drafts: {}, sending: {} };
	const fields = {};
	const waiting = [];
	const panes = { dataset: {} };
	const later = (id) => ({ then: (done) => { waiting.push([id, done]); return { catch: () => {} }; } });
	const thread = {};

	Object.defineProperty(thread, 'innerHTML', { set: () => { fields.replybody = { value: '', scrollIntoView: () => made.scrolled() }; } });

	const names = ['state', 'el', 'call', 'send', 'panes', 'root', 'S', 'I', 'show', 'badge', 'markActive', 'notice', 'load', 'fail', 'esc', 'format', 'avatar', 'message'];
	const none = () => '';
	const made = new Function(...names, `${source('openItem')}\n${source('sendReply')}\nreturn { openItem, sendReply };`)(
		state, (name) => (name === 'thread' ? thread : name === 'messages' ? {} : fields[name] ?? null), (task, data) => later(data.id), () => later('sent'), panes,
		{ querySelector: () => null, dataset: {} }, {}, {}, (view) => { panes.dataset.view = view; }, none, none, none, none, none, none, none, none, none,
	);
	const answer = (id) => {
		const index = waiting.findIndex((entry) => entry[0] === id);
		const [[, done]] = waiting.splice(index, 1);

		done(id === 'sent' ? true : { unread: 0, items: [{ id, type: 'message', from: 'Anna', from_id: 5 }] });
	};

	return Object.assign(made, { answer, fields, state, waiting });
};

test('a late answer does not replace the conversation which was opened after it', () => {
	const inbox = conversations();

	inbox.openItem(1, 'message', '');
	inbox.openItem(2, 'message', '');
	inbox.answer(2);
	inbox.fields.replybody.value = 'For the second';
	inbox.answer(1);
	assert.deepEqual([inbox.state.open, inbox.fields.replybody.value], [2, 'For the second']);
});

test('the answer which is typed stays with its conversation, also while the one of another is sent', () => {
	const inbox = conversations();

	inbox.openItem(1, 'message', '');
	inbox.answer(1);
	inbox.fields.replybody.value = 'For the first';
	inbox.openItem(2, 'message', '');
	inbox.answer(2);
	assert.equal(inbox.fields.replybody.value, '');
	inbox.fields.replybody.value = 'For the second';
	inbox.openItem(1, 'message', '');
	inbox.answer(1);
	assert.equal(inbox.fields.replybody.value, 'For the first');

	inbox.sendReply(null);
	inbox.openItem(2, 'message', '');
	inbox.answer(2);
	inbox.answer('sent');
	assert.deepEqual([inbox.fields.replybody.value, inbox.waiting.length], ['For the second', 0]);
	inbox.openItem(1, 'message', '');
	inbox.answer(1);
	assert.equal(inbox.fields.replybody.value, '');
});

test('the conversation which is opened again while its answer is on its way does not send it again', () => {
	const inbox = conversations();
	const sent = () => inbox.waiting.filter(([id]) => id === 'sent').length;

	inbox.openItem(1, 'message', '');
	inbox.answer(1);
	inbox.fields.replybody.value = 'Hello';
	inbox.sendReply(null);
	inbox.openItem(1, 'message', '');
	inbox.answer(1);
	assert.equal(inbox.fields.replybody.value, 'Hello');
	inbox.sendReply(null);
	assert.equal(sent(), 1);
	inbox.answer('sent');
	assert.equal(inbox.fields.replybody.value, '');
	inbox.fields.replybody.value = 'Again';
	inbox.sendReply(null);
	assert.equal(sent(), 1);
});

test('what is typed while an answer or a new message is on its way stays', () => {
	const inbox = conversations();

	inbox.openItem(1, 'message', '');
	inbox.answer(1);
	inbox.fields.replybody.value = 'Hello';
	inbox.sendReply(null);
	inbox.fields.replybody.value = 'Hello, one more thing';
	inbox.answer('sent');
	assert.equal(inbox.fields.replybody.value, 'Hello, one more thing');

	const fields = { 'kinbox-to': { value: 'a' }, 'kinbox-subject': { value: 'b' }, 'kinbox-body': { value: 'c' } };
	const names = ['document', 'send', 'recipientId', 'show', 'setFilter', 'load'];
	let arrive;

	new Function(...names, `${source('sendNew')}\nreturn sendNew;`)(
		{ getElementById: (id) => fields[id] ?? null }, () => ({ then: (done) => { arrive = done; } }), () => 0, () => {}, () => {}, () => {},
	)(null);
	fields['kinbox-body'].value = 'The next one';
	arrive(true);
	assert.deepEqual([fields['kinbox-subject'].value, fields['kinbox-body'].value], ['', 'The next one']);
});

test('the choice for e-mails goes back when it is not saved', async () => {
	const change = code.match(/target\.id === 'kinbox-email'\) \{([\s\S]*?)\n {8}\}/)[1];
	const target = { checked: false };
	const errors = [];

	new Function('call', 'fail', 'target', change)(() => Promise.reject(new Error('Expired')), (error) => errors.push(error.message), target);
	assert.equal(target.disabled, true, 'no second click before the answer');
	await new Promise((done) => { setTimeout(done, 5); });
	assert.deepEqual([target.checked, errors, target.disabled], [true, ['Expired'], false]);
});

test('on a phone the newest message and the field for the answer come into view', () => {
	const inbox = conversations();
	const seen = [];

	inbox.fields.listpane = { offsetParent: {} };
	inbox.scrolled = () => seen.push('answer');
	inbox.openItem(1, 'message', '');
	inbox.answer(1);
	assert.deepEqual(seen, []);
	inbox.fields.listpane.offsetParent = null;
	inbox.openItem(2, 'message', '');
	inbox.answer(2);
	assert.deepEqual(seen, ['answer']);
});

test('the cards leave the corner of the popups of the forum', () => {
	const read = (file) => readFileSync(new URL('../../../src/' + file, import.meta.url), 'utf8').replace(/\r/g, '');

	assert.match(read('site/template/aurelia/assets/js/notifications.js'), /container\.id = 'kunena-notify'/);
	assert.match(read('plugins/plg_kunena_inbox/tmpl/toast.css'), /body:has\(#kunena-notify\) \.kinbox-toasts \{\n {2}inset-block: 1rem auto;\n\}/);
});

test('a name with a dollar sign is shown as it is', () => {
	const format = new Function(`${source('format')}\nreturn format;`)();
	const toast = readFileSync(new URL('../../../src/plugins/plg_kunena_inbox/tmpl/toast.js', import.meta.url), 'utf8');

	assert.equal(format('Reply to %s', 'Ca$$h $&'), 'Reply to Ca$$h $&');
	assert.match(toast, /replace\('%s', \(\) => item\.from\)/);
});

test('an old conversation has no field for an answer when the private messages are off', () => {
	assert.match(code, /data-messages="<\?php echo \$messages \? 1 : 0; \?>"/);
	assert.match(code, /canSend = root\.dataset\.messages === '1'/);
	assert.match(code, /\(otherId > 0 && canSend \? '<div class="kinbox-replybox">'/);
});

test('the name to block stays in its field when the answer refuses it', async () => {
	const block = async (answer) => {
		const field = { value: 'Jon' };
		const action = code.match(/case 'blockname':([\s\S]*?)break;/)[1];
		const names = ['call', 'renderBlocked', 'notice', 'fail', 'document'];

		new Function(...names, `${source('blockCall')}\n${action}`)(answer, () => {}, () => {}, () => {}, { getElementById: () => field });
		await new Promise((done) => { setTimeout(done, 5); });

		return field.value;
	};

	assert.equal(await block(() => Promise.reject(new Error('No such user'))), 'Jon');
	assert.equal(await block(() => Promise.resolve({ blocked: [] })), '');
});
