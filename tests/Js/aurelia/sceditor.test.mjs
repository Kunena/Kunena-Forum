/**
 * The tags, the poll and the buttons which Kunena adds to SCEditor (src/site/template/aurelia/assets/js/sceditor.js), on an editor of the
 * test which only keeps what it is given. Run: npm run test:js
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { lateAnswer, openPage, settle } from '../support/page.mjs';

const escapeEntities = (text) => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');

const open = ({ html = '', options = {}, text = '', prepare = () => {}, ...more } = {}) => {
	const tags = {};
	const commands = { source: {} };
	const editors = new Map();
	const sceditor = {
		escapeEntities,
		plugins: {},
		command: { set: (name, command) => { commands[name] = command; }, get: (name) => commands[name] },
		formats: { bbcode: { set: (name, tag) => { tags[name] = tag; } } },
		create(textarea, settings) {
			editors.set(textarea.id, {
				settings,
				value: textarea.value,
				commands: { ...commands },
				val() { return this.value; },
				getContentAreaContainer: () => page.frame,
				getBody: () => page.body,
				wysiwygEditorInsertHtml: (code) => page.inserted.push(code),
				bind(name, callback) { (this.bound ??= []).push(callback); },
				write(value) {
					this.value = value;
					this.bound.forEach((callback) => callback());
				},
			});
		},
		instance: (textarea) => editors.get(textarea?.id),
	};
	const page = openPage(`<form><button id="form_submit_button" disabled></button><textarea id="message">${text}</textarea><textarea id="message_private"></textarea>
		<select id="postcatid"><option value="1">A</option><option value="2">B</option></select><div id="poll_options"></div></form>${html}`, {
		options: { 'com_kunena.editor_type': 'sceditor', ...options }, globals: { sceditor, alert: (message) => page.alerts.push(message) }, ...more,
	});

	page.alerts = [];
	page.inserted = [];
	prepare(page);
	page.run('src/site/template/aurelia/assets/js/sceditor.js');

	return Object.assign(page, { tags, commands, sceditor, editors });
};

/** [tag=default]content[/tag] as the editor shows it. The parser gives the content escaped. */
const shown = (page, tag, content, attrs = {}) => page.tags[tag].html({ val: `[${tag}${attrs.defaultattr ? '=' + attrs.defaultattr : ''}]`, closing: { val: `[/${tag}]` } }, attrs, escapeEntities(content));
const element = (page, html) => {
	const holder = page.document.createElement('div');

	holder.innerHTML = html;

	return holder.children[0];
};

test('the videos: the player of each provider, and the same bbcode back', () => {
	const page = open();
	const videos = {
		youtube: ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=5', '//www.youtube-nocookie.com/embed/dQw4w9WgXcQ'],
		vimeo: ['https://vimeo.com/12345/', '//player.vimeo.com/video/12345'],
		dailymotion: ['https://dai.ly/x7abc', '//www.dailymotion.com/embed/video/x7abc'],
		facebook: ['https://www.facebook.com/video/video.php?v=99', 'https://www.facebook.com/video/embed?video_id=99'],
		twitch: ['https://www.twitch.tv/some_one/v/77', '//player.twitch.tv/?video=v77'],
	};

	Object.entries(videos).forEach(([type, [address, player]]) => {
		const frame = element(page, shown(page, 'video', address, { defaultattr: type }));

		assert.equal(frame.getAttribute('src'), player, type);
		assert.equal(page.tags.video.format(frame), `[video=${type}]${address}[/video]`);
	});
});

test('a pasted YouTube address becomes the [video] of the forum', () => {
	const page = open();

	page.sceditor.dom = { closest: () => null, removeAttr: (node, name) => node.removeAttribute(name), is: () => false };
	page.window.sceditor = page.sceditor;
	page.run('src/media/kunena/core/js/sceditor/autoyoutube.js');

	const data = { text: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' };

	new page.sceditor.plugins.autoyoutube().signalPasteRaw.call({ currentNode: () => null }, data);

	const frame = element(page, data.html);

	assert.equal(frame.getAttribute('src'), 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ');
	// Which tag the editor writes: the one whose attribute the frame has ([youtube] of SCEditor or [video] of Kunena).
	assert.equal(frame.hasAttribute('data-youtube-id'), false);
	assert.ok(Object.keys(page.tags.video.tags.iframe).every((name) => frame.hasAttribute(name)));
	assert.equal(page.tags.video.format(frame), '[video=youtube]https://www.youtube.com/watch?v=dQw4w9WgXcQ[/video]');
});

test('a video: an address with the signs of a replacement keeps them', () => {
	const page = open();
	const address = 'https://youtu.be/dQw4w9WgXcQ?a=$&b=$$c$`';

	assert.equal(page.tags.video.format(element(page, shown(page, 'video', address, { defaultattr: 'youtube' }))), `[video=youtube]${address}[/video]`);
});

test('a video of an unknown provider or without an id stays a text', () => {
	const page = open();

	assert.equal(shown(page, 'video', 'https://x.org/?a=1&b=2', { defaultattr: 'other' }), '[video=other]https://x.org/?a=1&amp;b=2[/video]');
	assert.equal(shown(page, 'video', 'no address', { defaultattr: 'vimeo' }), '[video=vimeo]no address[/video]');
});

test('the embeds keep their content and attributes, and cannot add markup', () => {
	const page = open();

	['soundcloud', 'ebay', 'instagram', 'tweet'].forEach((tag) => {
		const box = element(page, shown(page, tag, 'a&b', { defaultattr: '1" onclick="x', size: '2', 'bad name"': 'x' }));

		assert.equal(box.hasAttribute('onclick'), false);
		assert.equal(page.tags[tag].format(box, box.textContent), `[${tag}=1" onclick="x size=2]a&b[/${tag}]`);
	});

	const map = element(page, shown(page, 'map', 'Utrecht', { type: 'hybrid', zoom: '10', other: 'x' }));

	assert.equal(page.tags.map.format(map, map.textContent), '[map type=hybrid zoom=10]Utrecht[/map]');
});

test('the id of a mention is a number', () => {
	const page = open();

	assert.equal(page.tags.mention.html({}, { userid: '5' }, 'Anna'), '<span class="kmention" data-kmention-userid="5">Anna</span>');
	assert.match(page.tags.mention.html({}, { userid: 'x"style="' }, 'Anna'), /userid="0">/);
});

test('the toolbar has the buttons of the template by their whole names', () => {
	const toolbar = (buttons, more = {}) => open({ options: { 'com_kunena.template_editor_buttons_configuration': buttons, ...more } }).editors.get('message').settings.toolbar;

	assert.equal(toolbar('bold, unlink,maximize,source'), 'bold|unlink|source,maximize');
	assert.equal(toolbar('bold', { 'com_kunena.pollcategoriesid': '{}' }), 'bold|poll');
	assert.match(open().editors.get('message_private').settings.toolbar, /email\|emoticon/);
});

test('the form can be sent when one of the two editors has a text', () => {
	const page = open();
	const submit = page.byId('form_submit_button');

	page.editors.get('message_private').write('x');
	assert.equal(submit.disabled, false);
	page.editors.get('message').write('');
	assert.equal(submit.disabled, false);
	page.editors.get('message_private').write('');
	assert.equal(submit.disabled, true);
	// A file is on its way (upload.main.js): the form was enabled by the next key, and the message was sent without the file.
	submit.dataset.kunenaUploading = '1';
	page.editors.get('message').write('Text');
	assert.equal(submit.disabled, true);
	assert.equal(open({ text: 'Old text' }).byId('form_submit_button').disabled, false);
});

test('a private file can be sent without a text, as long as it is in the list', () => {
	const page = open({ html: '<div id="kattach-list"><input id="kattach-7"><input id="attachment_private" value="6,7"></div>' });
	const submit = page.byId('form_submit_button');

	page.editors.get('message').write('');
	assert.equal(submit.disabled, false);
	page.byId('kattach-7').remove();
	page.editors.get('message').write('');
	assert.equal(submit.disabled, true);
});

test('the text of the quick reply goes into a new message only', () => {
	const stored = { copyKunenaeditor: 'Copied' };
	const page = open({ stored });

	assert.equal(page.editors.get('message').value, 'Copied');
	assert.deepEqual(page.localStorage.values(), {});
	assert.equal(page.find('form').hasAttribute('data-kunena-unsent'), true, 'leaving asks first');

	assert.equal(open({ stored, text: 'Older' }).editors.get('message').value, 'Older\n\nCopied', 'an older text was put back');

	const mine = open({ stored, text: 'Mine', html: '<input id="kmessageid">' });

	assert.equal(mine.editors.get('message').value, 'Mine');
	assert.deepEqual(mine.localStorage.values(), {}, 'it does not come into the next message');
	assert.equal(mine.find('form').hasAttribute('data-kunena-unsent'), false);
	assert.equal(open({ blocked: true }).editors.size, 2);
});

test('a pasted image is refused, the text next to it is kept', () => {
	const page = open();
	const paste = (html) => {
		const data = { html, text: 'text' };

		new page.sceditor.plugins.kunenapaste().signalPasteRaw(data);

		return data;
	};

	assert.deepEqual(paste('<p>a<img src="data:x">b</p>'), { html: '<p>ab</p>', text: 'text' });
	assert.deepEqual(paste('<p><img src="data:x"></p>'), { html: '', text: '' });
	assert.equal(page.alerts.length, 2);
	assert.deepEqual(paste('<p>only text</p>'), { html: '<p>only text</p>', text: 'text' });
	assert.equal(page.alerts.length, 2);
});

/** The dialog of the poll button. */
const poll = (page) => {
	let dialog;
	const editor = { createDropDown: (caller, name, content) => { dialog = content; }, closeDropDown() {} };

	page.editors.get('message').commands.poll.exec.call(editor, null);

	return dialog;
};
const fields = (page) => page.all('#poll_options input').map((input) => [input.name, input.value]);

test('a poll goes into the form, and comes back into the dialog', () => {
	const page = open({ options: { 'com_kunena.pollcategoriesid': '{"1":1}' } });
	const dialog = poll(page);

	dialog.querySelector('#polltitle').value = 'Which?';
	dialog.querySelector('#polllifespan').value = '2027-01-31';
	['A', 'B', 'C'].forEach((text, i) => {
		dialog.querySelector('.addpolloption').click();
		dialog.querySelector('#poll_option' + (i + 1)).value = text;
	});
	dialog.querySelector('.removepolloption').click();
	dialog.querySelector('.button').click();

	const sent = [['poll_title', 'Which?'], ['poll_time_to_live', '2027-01-31'], ['polloptionsID[new1]', 'A'], ['polloptionsID[new2]', 'B']];

	assert.deepEqual(fields(page), sent);
	poll(page).querySelector('.button').click();
	assert.deepEqual(fields(page), sent);
});

test('a poll has no more options than the forum keeps', () => {
	const page = open({ options: { 'com_kunena.pollcategoriesid': '{"1":1}' }, html: '<input id="nb_options_allowed" value="2">' });
	const dialog = poll(page);
	const add = dialog.querySelector('.addpolloption');

	[1, 2, 3].forEach(() => add.click());
	assert.deepEqual([dialog.querySelectorAll('#sceditor_poll_options input').length, add.disabled], [2, true]);
	dialog.querySelector('.removepolloption').click();
	assert.equal(add.disabled, false);
});

test('Enter in a field of a dialog is for the dialog, not for the message', () => {
	const page = open({ options: { 'com_kunena.pollcategoriesid': '{"1":1}' } });
	const dialog = poll(page);
	const dropdown = page.document.createElement('div');

	dropdown.className = 'sceditor-dropdown';
	page.find('form').append(dropdown);
	dropdown.append(dialog);
	dialog.querySelector('#polltitle').value = 'Which?';
	dialog.querySelector('.addpolloption').click();
	dialog.querySelector('#poll_option1').value = 'A';
	assert.equal(page.press(dialog.querySelector('#polltitle'), 'Enter').defaultPrevented, true);
	assert.deepEqual(fields(page).slice(0, 1), [['poll_title', 'Which?']]);
	assert.equal(page.press(page.byId('message'), 'Enter').defaultPrevented, false);
});

test('the label of a poll option is a text of the language', () => {
	const page = open({ options: { 'com_kunena.pollcategoriesid': '{"1":1}' }, texts: { COM_KUNENA_POLL_OPTION_NAME: 'Optie' } });
	const dialog = poll(page);

	dialog.querySelector('.addpolloption').click();
	assert.equal(dialog.querySelector('#poll_option_label1').textContent, 'Optie 1');
});

test('the poll of an edited topic keeps the ids of its options', () => {
	const page = open({ html: `<input id="poll_exist_edit"><input id="ckeditor_dialog_polltitle" value="Old"><input id="ckeditor_dialog_polltimetolive" value="2027-02-03 00:00:00">
		<input class="ckeditor_dialog_polloption" id="ckeditor_dialog_polloption41" value="Yes">` });

	poll(page).querySelector('.button').click();
	assert.deepEqual(fields(page), [['poll_title', 'Old'], ['poll_time_to_live', '2027-02-03'], ['polloptionsID[41]', 'Yes']]);
});

test('options of a poll without a title go nowhere: the poll of the topic would be removed', () => {
	const page = open({ html: `<input id="poll_exist_edit"><input id="ckeditor_dialog_polltitle" value="Old"><input class="ckeditor_dialog_polloption" id="ckeditor_dialog_polloption41" value="Yes">` });
	const dialog = poll(page);

	dialog.querySelector('#polltitle').value = ' ';
	dialog.querySelector('.button').click();
	assert.deepEqual(fields(page), []);
	dialog.querySelector('#polltitle').value = 'New';
	dialog.querySelector('.button').click();
	assert.deepEqual(fields(page).slice(0, 1), [['poll_title', 'New']]);
});

test('an emoticon gets a space after a word, as the forum shows it only there', () => {
	const page = open();

	assert.equal(page.editors.get('message').settings.emoticonsCompat, true);
	assert.equal(page.editors.get('message_private').settings.emoticonsCompat, true);
});

test('no poll in a category without polls, nor when the poll cannot be changed', () => {
	const page = open({ options: { 'com_kunena.pollcategoriesid': '{"1":1}' } });

	page.choose(page.byId('postcatid'), '2');
	assert.equal(poll(page), undefined);
	assert.equal(poll(open({ html: '<input id="poll_exist_edit">', options: { 'com_kunena.pollEditRefused': 'Has votes' } })), undefined);
});

/** An editor whose text ends at the cursor: page.write(text) types it, page.key(number) is a key. */
const mentions = (server, options = {}) => {
	const page = open({
		server,
		options: { 'com_kunena.kunena_url_topic_get_mentions': '/mentions?x=1', ...options },
		prepare(page) {
			const node = { nodeType: 3, textContent: '' };
			const rect = { left: 10, bottom: 20 };
			const range = {
				setStart: (at, offset) => { range.from = offset; }, setEnd: (at, offset) => { range.to = offset; },
				deleteContents: () => page.inserted.push(node.textContent.slice(range.from, range.to)),
			};

			page.body = page.document.createElement('div');
			page.frame = {
				getBoundingClientRect: () => ({ left: 100, top: 200 }),
				contentDocument: { createRange: () => range },
				contentWindow: { getSelection: () => ({
					rangeCount: 1, isCollapsed: true, anchorNode: node, anchorOffset: node.textContent.length, removeAllRanges() {}, addRange() {}, getRangeAt: () => ({ getClientRects: () => [rect] }),
				}) },
			};
			page.write = async (text) => {
				node.textContent = text;
				page.fire(page.body, 'input');
				await settle();
			};
			page.key = (which) => {
				const event = page.fire(page.body, 'keydown', { which });

				page.fire(page.body, 'keyup', { which });

				return event.defaultPrevented;
			};
		},
	});

	page.menu = page.find('.kmention-menu');
	page.names = () => (page.visible(page.menu) ? page.menu.children.map((item) => item.textContent) : null);

	return page;
};
const USERS = JSON.stringify([{ userid: 5, username: 'Anna', avatar: '/a.png' }, { userid: '6"x', username: 'Hans <b>' }, { userid: 7, username: 'Bob' }]);

test('mentions: an @ shows the users of the topic whose name has the letters, and takes the place of them', async () => {
	const page = mentions(() => USERS);

	await page.write('mail@an');
	assert.equal(page.names(), null, 'an address is no mention');
	assert.equal(page.key(13), false, 'Enter is a new line while there is no list');
	await page.write('Hello @AN');
	assert.deepEqual(page.names(), ['Anna', 'Hans <b>']);
	assert.equal(page.all('.kmention-menu img').length, 1);
	assert.equal(page.key(38), true);
	assert.equal(page.find('.kmention-menu .active').textContent, 'Hans <b>');
	page.key(40);
	page.key(40);
	assert.equal(page.key(13), true);
	assert.deepEqual(page.inserted, ['@AN', '<span class="kmention" data-kmention-userid="6">Hans &lt;b&gt;</span>&nbsp;']);
	assert.equal(page.names(), null);
	await page.write('@x');
	assert.equal(page.names(), null);
	assert.equal(page.requests.length, 1, 'the users are asked once');
});

test('mentions: Escape and a click beside the editor close the list, a press on a name takes it', async () => {
	const page = mentions(() => USERS);

	await page.write('@bo');
	assert.equal(page.key(27), true);
	assert.equal(page.names(), null);
	await page.write('@bo');
	page.fire(page.body, 'blur');
	await page.wait(200);
	assert.equal(page.names(), null);
	await page.write('@bo');
	page.fire(page.menu.children[0], 'mousedown');
	assert.equal(page.inserted[0], '@bo');
});

test('mentions: in a new topic the server searches, for the category', async () => {
	const page = mentions(() => USERS, { 'com_kunena.mentions_search': 1 });

	page.byId('postcatid').value = '2';
	await page.write('@zz&');
	assert.deepEqual(page.requests[0].query, { x: '1', catid: '2', q: 'zz&' });
	assert.equal(page.names().length, 3, 'found on another name of the user');
});

test('mentions: an answer which comes after the name is finished or the list is closed opens no list', async () => {
	for (const search of [0, 1]) {
		for (const leave of [(page) => page.write('@an and'), (page) => page.fire(page.body, 'blur')]) {
			const late = lateAnswer();
			const page = mentions(() => late.answer, { 'com_kunena.mentions_search': search });

			await page.write('@an');
			await leave(page);
			await page.wait(200);
			late.send(USERS);
			await settle();
			assert.equal(page.names(), null);
		}
	}
});

test('mentions: with a slow server the list is the one of the last letters, and the whole text after the @ is replaced', async () => {
	const answers = [];
	const page = mentions(() => {
		answers.push(lateAnswer());

		return answers.at(-1).answer;
	});

	await page.write('@a');
	await page.write('@bo');
	answers.reverse().forEach((late) => late.send(USERS));
	await settle();
	assert.deepEqual(page.names(), ['Bob']);
	page.key(9);
	assert.equal(page.inserted[0], '@bo');
});

test('the buttons of the embeds put their tag into the text, nothing without a value', () => {
	const page = open();
	const insert = (name, values) => {
		let dialog;
		const inserted = [];
		const editor = { _: (text) => text, insert: (text) => inserted.push(text), closeDropDown: () => inserted.push('closed'), createDropDown: (caller, id, content) => { dialog = content; } };

		page.commands[name].exec.call(editor, null);
		Object.entries(values).forEach(([id, value]) => { dialog.querySelector('#' + id).value = value; });
		dialog.querySelector('.button').click();

		return inserted;
	};

	[['soundcloud', 'soundcloud_id', 'soundcloud'], ['ebay', 'ebay_id', 'ebay'], ['instagram', 'instagram_id', 'instagram'], ['x_social', 'tweet_id', 'tweet']].forEach(([name, field, tag]) => {
		assert.deepEqual(insert(name, { [field]: '12' }), [`[${tag}]12[/${tag}]`, 'closed']);
		assert.deepEqual(insert(name, {}), ['closed']);
	});
	assert.deepEqual(insert('map', { city: 'Utrecht', 'type-select': 'satellite', 'zoom-select': '8' }), ['[map type=satellite zoom=8]Utrecht[/map]', 'closed']);
	assert.deepEqual(insert('map', {}), ['closed']);
	assert.deepEqual(insert('video', { videotype: 'vimeo', videourl: 'https://vimeo.com/1' }), ['[video=vimeo]https://vimeo.com/1[/video]', 'closed']);
	assert.deepEqual(insert('video', {}), ['closed']);
});

test('the poll button says why a poll cannot be changed', () => {
	const page = open({ html: '<a class="sceditor-button-poll" id="button"></a><input id="poll_exist_edit">', options: { 'com_kunena.pollEditRefused': 'Has votes' } });

	assert.equal(page.byId('button').title, 'Has votes');
	assert.equal(page.byId('button').classList.contains('disabled'), true);
	assert.equal(open({ html: '<a class="sceditor-button-poll" id="button"></a>' }).byId('button').classList.contains('disabled'), true);
});

test('the video dialog has no fields which do nothing', () => {
	const page = open();
	let dialog;

	page.commands.video._dropDown({ _: (text) => text, createDropDown: (caller, name, content) => { dialog = content; } }, null);

	assert.deepEqual([...dialog.querySelectorAll('select, input')].map((field) => field.id).filter(Boolean), ['videotype', 'videourl']);
});

test('mentions: a name with a capital İ replaces only the text after the @', async () => {
	const page = mentions(() => JSON.stringify([{ userid: 5, username: 'İbrahim' }]));

	await page.write('hi @İb');
	assert.deepEqual(page.names(), ['İbrahim']);
	page.key(13);
	assert.equal(page.inserted[0], '@İb');
});

test('mentions: a list which could not be loaded is asked again', async () => {
	let answer = 503;
	const page = mentions(() => answer);

	await page.write('@a');
	assert.equal(page.names(), null);
	answer = USERS;
	await page.write('@an');
	assert.deepEqual(page.names(), ['Anna', 'Hans <b>']);
});

test('a video keeps its size, and gets no line breaks as text', () => {
	const page = open();
	const back = (tag, content) => {
		const html = page.tags.video.html({ val: tag, closing: { val: '[/video]' } }, { defaultattr: 'youtube' }, content);

		return page.tags.video.format(element(page, html));
	};

	assert.equal(back('[video=youtube width=300 height=200]', 'https://youtu.be/abcdefghijk'), '[video=youtube width=300 height=200]https://youtu.be/abcdefghijk[/video]');
	assert.equal(back('[video=youtube]', '<br />https://youtu.be/abcdefghijk<br />'), '[video=youtube]https://youtu.be/abcdefghijk[/video]');
});
