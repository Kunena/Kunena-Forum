/**
 * The files of a message (src/media/kunena/core/js/upload.main.js): the script runs in a page of the tests (tests/Js/support/page.mjs),
 * with an uploader, an editor and a server of the test.
 *
 * Run: npm run test:js
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { lateAnswer, openPage, settle } from '../support/page.mjs';

const tag = (id, name) => `[attachment=${id}]${name}[/attachment]`;

/** The form of a message with the script started: the page, the text of the editor, the requests and the callbacks of the uploader. */
async function form({ options = {}, text = '', messageId = '', files = {}, server = () => ({}), input = '<input id="fileupload">', submit = '' } = {}) {
	const asks = [];
	const page = openPage(`
		<div id="kattachments-message-container"></div><div id="files"></div><div id="kattach-list"></div><div id="progress" hidden></div>
		<div id="progress-bar"></div><button id="remove-all" hidden></button><button id="insert-all" hidden></button><button id="set-secure-all" hidden></button>
		<button id="form_submit_button"${submit}></button><button id="form_draft_button"></button>${input}<textarea id="message"></textarea>
		<input id="kmessageid" value="${messageId}"><input id="kunena_upload" value="3"><input id="postcatid"><input id="kunena_upload_files_url">`, {
		options: {
			'com_kunena.ckeditor_config': {},
			'com_kunena.kunena_upload_files_rem': '/remove',
			'com_kunena.kunena_upload_files_set_inline': '/inline?x=1',
			'com_kunena.kunena_upload_files_set_private': '/private?x=1',
			'com_kunena.kunena_upload_files_preload': '/preload',
			...options,
		},
		server: (request) => {
			const asked = { url: request.path, ids: JSON.parse(request.query.files_id ?? 'null'), fields: Object.fromEntries(request.fields) };

			asks.push(asked);

			if (files instanceof Promise && asked.url === '/preload') {
				return files.then((all) => ({ files: all }));
			}

			const answer = asked.url === '/preload' ? { files } : { result: true, ...server(asked) };

			return { ...answer, status: answer.refused ? 403 : 200 };
		},
	});
	const { document, byId } = page;

	page.text = text;
	page.requests = asks;

	const editor = {
		insertText: (added) => { page.text += added; },
		getData: () => page.text,
		removeText: (pattern) => { page.text = page.text.replace(pattern, ''); },
	};

	page.window.KunenaEditor = { get: () => editor };
	page.window.KunenaUploader = { attach: (input, callbacks) => { page.uploader = callbacks; } };
	page.run('src/media/kunena/core/js/upload.main.js');
	await settle();

	page.shown = (id) => !byId(id).hidden && byId(id).style.display !== 'none';
	page.names = () => byId('kattach-list').children.map((input) => input.name);
	page.buttons = (kind) => document.querySelectorAll('#files button').filter((button) => button.dataset.kunenaAttachment === kind);
	/** Files are chosen: their items in the list, or false when they are refused. */
	page.choose = (...names) => {
		const chosen = names.map((name) => ({ name, size: 10, type: 'image/png' }));

		return page.uploader.accept(chosen) === false ? false : chosen.map((file) => page.uploader.add(file));
	};
	page.done = (item, id, name) => page.uploader.done({ success: true, location: '/' + name, data: { id, filename: name } }, item);
	page.upload = (id, name) => page.done(page.choose(name)[0], id, name);

	return page;
}

test('the form waits for every upload', async () => {
	const page = await form();
	const submit = page.byId('form_submit_button');
	const [first, second] = page.choose('a.png', 'b.png');

	assert.equal(submit.disabled, true);
	assert.equal(page.byId('form_draft_button').disabled, true, 'a draft waits too');
	page.done(first, 1, 'a.png');
	assert.equal(submit.disabled, true, 'the second file is still on its way');
	assert.equal(submit.dataset.kunenaUploading, '1', 'the editors do not enable the form meanwhile');
	page.uploader.fail('Network error', second);
	assert.equal(submit.disabled, false);
	assert.equal(submit.dataset.kunenaUploading, '');
	assert.equal(page.byId('form_draft_button').disabled, false);
	assert.match(second.textContent, /Network error/);
	assert.deepEqual(page.names(), ['attachments[1]', 'attachment[1]'], 'only the file which is on the server is sent with the form');
});

test('the removal of a file does not enable the form while another one is on its way', async () => {
	const page = await form();

	page.upload(1, 'a.png');
	page.choose('b.png');
	await page.buttons('remove')[0].click();
	assert.equal(page.byId('form_submit_button').disabled, true);
});

test('a file which the server refused shows its message as a text and does not count against the limit', async () => {
	const page = await form({ options: { 'com_kunena.kunena_upload_files_maxfiles': '1' } });
	const [item] = page.choose('a.exe');

	page.uploader.done({ success: false, message: '<b>Not allowed</b>' }, item);
	assert.equal(page.byId('form_submit_button').disabled, false);
	assert.equal(item.querySelector('.alert').textContent, '<b>Not allowed</b>');
	assert.notEqual(page.choose('b.png'), false, 'the place of the refused file is free again');
	assert.equal(page.choose('c.png'), false);
	assert.ok(page.byId('alert_max_file'));
});

test('a limit of 0 files is no limit', async () => {
	const page = await form({ options: { 'com_kunena.kunena_upload_files_maxfiles': '0' } });

	assert.equal(page.choose('a', 'b', 'c').length, 3);
});

test('an upload is checked against the category which is chosen in the form', async () => {
	const page = await form();
	const file = { name: 'a.png', size: 10, type: 'image/png' };

	assert.equal(page.uploader.params(file).catid, '3');
	page.byId('postcatid').value = '8';
	assert.equal(page.uploader.params(file).catid, '8');
});

test('Insert puts the file into the text, and the file can no longer be made private', async () => {
	const page = await form({ options: { 'com_kunena.privateMessage': 1 } });

	page.upload(5, 'a.png');
	await page.buttons('insert')[0].click();
	assert.equal(page.text, ' ' + tag(5, 'a.png'));
	assert.equal(page.buttons('private')[0].style.display, 'none');
	assert.deepEqual(page.requests, [{ url: '/inline', ids: [5], fields: {} }]);
});

test('Private keeps the file out of the text, and the form names it', async () => {
	const page = await form({ options: { 'com_kunena.privateMessage': 1 } });

	page.upload(5, 'a.png');
	page.upload(6, 'b.png');
	await page.buttons('private')[0].click();
	assert.equal(page.buttons('insert')[0].style.display, 'none');
	assert.equal(page.byId('attachment_private').value, '5');
	await page.buttons('private')[1].click();
	assert.equal(page.byId('attachment_private').value, '5,6');
	assert.equal(page.byId('set-secure-all').disabled, true);
});

test('a file which the server does not make private stays a normal one', async () => {
	const page = await form({ options: { 'com_kunena.privateMessage': 1 }, server: () => ({ refused: true }) });

	page.upload(5, 'a.png');
	await page.buttons('private')[0].click();
	assert.equal(page.buttons('private')[0].disabled, false);
	assert.equal(page.byId('attachment_private'), null);
});

test('Remove takes the file from the server, the list and the text', async () => {
	const page = await form({ text: `before ${tag(5, 'a.png')} after ${tag(55, 'c.png')}` });

	page.upload(5, 'a.png');
	await page.buttons('remove')[0].click();
	assert.equal(page.requests[0].fields.files_id_delete, '5');
	assert.equal(page.text, `before  after ${tag(55, 'c.png')}`);
	assert.deepEqual(page.names(), []);
	assert.equal(page.byId('files').children.length, 0);
	assert.equal(page.shown('remove-all'), false);
});

test('a double click on Remove asks the server once', async () => {
	const page = await form({ text: tag(5, 'a.png') });

	page.upload(5, 'a.png');

	const [button] = page.buttons('remove');

	await Promise.all([button.click(), button.click()]);
	await settle();
	assert.equal(page.requests.length, 1);
	assert.equal(button.disabled, false);
});

test('Remove takes the tag of a file with square brackets in its name out of the text', async () => {
	const page = await form({ text: `before ${tag(5, 'photo [1].jpg')} after ${tag(55, '[2024] c.png')}` });

	page.upload(5, 'photo [1].jpg');
	await page.buttons('remove')[0].click();
	assert.equal(page.text, `before  after ${tag(55, '[2024] c.png')}`);
});

test('a file which the server does not remove stays, with the reason', async () => {
	for (const [answer, reason] of [[{ refused: true, message: 'No right' }, 'No right'], [{ result: false }, 'COM_KUNENA_UPLOADED_LABEL_ERROR_REMOVE_FILE']]) {
		const page = await form({ text: tag(5, 'a.png'), server: () => answer });

		page.upload(5, 'a.png');
		await page.buttons('remove')[0].click();
		assert.equal(page.document.querySelectorAll('.attachment-removal-error').length, 1);
		assert.equal(page.document.querySelectorAll('.attachment-removal-error')[0].textContent, reason);
		assert.equal(page.text, tag(5, 'a.png'));
		assert.equal(page.names().length, 2);
	}
});

test('Insert all puts in every file once: not a private one, nor one which is in the text', async () => {
	const page = await form({ options: { 'com_kunena.privateMessage': 1 }, text: tag(1, 'a.png') });

	page.upload(1, 'a.png');
	page.upload(2, 'b.png');
	page.upload(3, 'c.png');
	await page.buttons('private')[2].click();
	await page.byId('insert-all').click();
	assert.equal(page.text, tag(1, 'a.png') + tag(2, 'b.png'));
	assert.deepEqual(page.requests.at(-1), { url: '/inline', ids: ['2'], fields: {} });
});

test('Remove all leaves the files of a quoted message alone', async () => {
	const quote = `[quote]${tag(99, 'theirs.png')}[/quote]`;
	const page = await form({ text: quote + tag(1, 'a.png') });

	page.upload(1, 'a.png');
	page.upload(2, 'b.png');
	await page.byId('remove-all').click();
	assert.deepEqual(page.requests.map((request) => request.fields.files_id_delete), ['1', '2']);
	assert.equal(page.text, quote);
});

test('Remove all takes a file which is still on its way too', async () => {
	const page = await form();
	const [small, large] = page.choose('small.png', 'large.png');

	page.done(small, 1, 'small.png');
	await page.byId('remove-all').click();
	assert.equal(page.byId('files').children.length, 0);
	assert.equal(page.byId('form_submit_button').disabled, true, 'the form waits for the file, else it stays on the server');

	page.done(large, 2, 'large.png');
	await settle();
	assert.deepEqual(page.names(), [], 'the message does not name the file');
	assert.deepEqual(page.requests.map((request) => request.fields.files_id_delete), ['1', '2']);
	assert.equal(page.byId('form_submit_button').disabled, false);
});

test('Remove all of a file whose upload then fails leaves an empty list and a form which can be sent', async () => {
	const page = await form({ options: { 'com_kunena.kunena_upload_files_maxfiles': 1 } });
	const [only] = page.choose('a.png');

	await page.byId('remove-all').click();
	page.uploader.fail('Network error', only);
	assert.equal(page.byId('files').children.length, 0);
	assert.equal(page.byId('form_submit_button').disabled, false);
	assert.notEqual(page.choose('b.png'), false, 'the removed file does not count against the limit');
});

test('Remove all stops at the first file which the server does not remove', async () => {
	const page = await form({ server: () => ({ refused: true }) });

	page.upload(1, 'a.png');
	page.upload(2, 'b.png');
	await page.byId('remove-all').click();
	assert.equal(page.requests.length, 1);
	assert.equal(page.byId('files').children.length, 2);
	assert.equal(page.shown('remove-all'), true);
});

test('Private for all the files leaves out the files which are in the text', async () => {
	const page = await form({ options: { 'com_kunena.privateMessage': 1 }, text: tag(1, 'a.png') });

	page.upload(1, 'a.png');
	page.upload(2, 'b.png');
	await page.byId('set-secure-all').click();
	assert.deepEqual(page.requests, [{ url: '/private', ids: ['2'], fields: {} }]);
	assert.equal(page.byId('attachment_private').value, '2');
	assert.deepEqual(page.buttons('private').map((button) => button.disabled), [false, true]);
	assert.equal(page.byId('set-secure-all').disabled, false, 'one file is still for everybody');
});

test('a file which is added after the buttons for all the files were used can be made private and put in too', async () => {
	const page = await form({ options: { 'com_kunena.privateMessage': 1 } });
	const [secure, insert] = [page.byId('set-secure-all'), page.byId('insert-all')];

	page.upload(1, 'a.png');
	secure.click();
	await settle();
	assert.equal(secure.disabled, true);
	page.upload(2, 'b.png');
	assert.equal(secure.disabled, false);
	assert.equal(secure.classList.contains('btn-success'), false);
	insert.click();
	await settle();
	assert.equal(page.text, tag(2, 'b.png'));
	page.upload(3, 'c.png');
	assert.equal(insert.classList.contains('btn-success'), false);
});

test('a file which arrives after "Private for all" can be made private too', async () => {
	const page = await form({ options: { 'com_kunena.privateMessage': true } });
	const secure = page.byId('set-secure-all');
	const [small, large] = page.choose('small.png', 'large.png');

	page.done(small, 1, 'small.png');
	await secure.click();
	assert.equal(secure.disabled, true);
	page.done(large, 2, 'large.png');
	assert.equal(secure.disabled, false, 'the second file is not private');
	assert.equal(secure.classList.contains('btn-success'), false);
});

test('an edited message opens with its files: a protected one by its hash, a private one without Insert', async () => {
	const page = await form({
		messageId: '12',
		options: { 'com_kunena.privateMessage': 1 },
		files: {
			1: { id: 1, name: 'a.png', image: true, path: '/a.png', protected: 0 },
			2: { id: 2, name: 'b.pdf', hash: 'abc', protected: 1 },
			3: { id: 3, name: 'c.pdf', protected: 32 },
		},
	});

	assert.equal(page.requests[0].fields.mes_id, '12');
	assert.deepEqual(page.byId('kattach-list').children.filter((input) => input.placeholder).map((input) => input.placeholder), ['a.png', 'abc', 'c.pdf']);
	assert.deepEqual(page.buttons('insert').map((button) => button.style.display === 'none'), [false, false, true]);
	assert.deepEqual(page.buttons('private').map((button) => button.disabled), [false, false, true]);
	await page.byId('insert-all').click();
	assert.equal(page.text, tag(1, 'a.png') + tag(2, 'abc'));
});

test('a file which was put in, but is not in the text of the message, can be put in or made private', async () => {
	const file = (id, name) => ({ id, name, path: `/media/${name}`, inline: true, protected: 0 });
	const page = await form({
		messageId: '12',
		options: { 'com_kunena.privateMessage': 1 },
		text: tag(2, 'b.pdf') + '[attachment]C.pdf[/attachment]',
		files: { 1: file(1, 'a.pdf'), 2: file(2, 'b.pdf'), 3: file(3, 'c.pdf') },
	});

	assert.deepEqual(page.buttons('insert').map((button) => button.classList.contains('btn-success')), [false, true, true]);
	assert.deepEqual(page.buttons('private').map((button) => button.style.display === 'none'), [false, true, true]);
});

test('the uploads of a post which was refused are back, the private ones named again', async () => {
	const page = await form({ submit: ' disabled', options: { 'com_kunena.pending_files': [{ id: 7, name: 'a.png' }, { id: 8, name: 'b.png', protected: 32 }] } });

	assert.deepEqual(page.names(), ['attachments[7]', 'attachment[7]', 'attachments[8]', 'attachment[8]', 'attachment_private']);
	assert.equal(page.byId('attachment_private').value, '8');
	// The private one is a message too: the button stayed off until a text was typed.
	assert.equal(page.byId('form_submit_button').disabled, false);
});

test('a file of the message which was marked private in a refused edit is still marked', async () => {
	const page = await form({
		messageId: '12',
		options: { 'com_kunena.privateMessage': 1, 'com_kunena.private_files': [2] },
		files: { 1: { id: 1, name: 'a.png', protected: 0 }, 2: { id: 2, name: 'b.pdf', protected: 0 } },
	});

	assert.equal(page.byId('attachment_private')?.value, '2');
	assert.deepEqual(page.buttons('private').map((button) => button.disabled), [false, true]);
	assert.deepEqual(page.buttons('insert').map((button) => button.style.display === 'none'), [false, true]);
});

test('the name of a file is a text, never markup', async () => {
	const page = await form();
	const name = '<img src=x onerror=alert(1)>.png';
	const [item] = page.choose(name);

	assert.equal(item.querySelector('span').textContent, name);
	assert.equal(item.querySelectorAll('img').length, 0);
});

test('"Remove all" takes a refused file off the list too', async () => {
	const page = await form();
	const [item] = page.choose('a.exe');

	page.uploader.done({ success: false, message: 'Refused' }, item);
	assert.equal(page.byId('files').children.length, 1);
	await page.byId('remove-all').click();
	await settle();
	assert.equal(page.byId('files').children.length, 0);
});

test('too many files twice is one alert', async () => {
	const page = await form({ options: { 'com_kunena.kunena_upload_files_maxfiles': 1 } });

	assert.equal(page.choose('a.png', 'b.png'), false);
	assert.equal(page.choose('a.png', 'b.png'), false);
	assert.equal(page.all('#alert_max_file').length, 1);
});

test('Insert all takes the whole number of a file, also one of nine digits', async () => {
	const page = await form();

	page.upload(100000129, 'a.png');
	await settle();
	await page.byId('insert-all').click();
	await settle();
	assert.equal(page.text, tag(100000129, 'a.png'));
});

test('a user who may not upload can still remove the files of the message', async () => {
	const page = await form({ input: '', messageId: '7', text: tag(5, 'a.txt'), files: { 5: { id: 5, name: 'a.txt', image: false, inline: true, protected: 0 } } });

	assert.equal(page.uploader, undefined);
	assert.equal(page.buttons('remove').length, 1);

	page.buttons('remove')[0].click();
	await settle();

	assert.equal(page.requests.filter((request) => request.url === '/remove').length, 1);
	assert.equal(page.buttons('remove').length, 0);
	assert.equal(page.text, '');
});

test('a file which is chosen while "Remove all" removes the others stays in the list', async () => {
	const late = lateAnswer();
	const page = await form();
	const { fetch } = page.window;

	page.upload(1, 'a.png');
	page.window.fetch = async (...args) => {
		await late.answer;

		return fetch(...args);
	};
	page.byId('remove-all').click();
	await settle();

	const [item] = page.choose('new.png');

	late.send();
	await settle();
	await settle();
	page.done(item, 2, 'new.png');
	assert.deepEqual(page.names(), ['attachments[2]', 'attachment[2]']);
	assert.match(page.byId('files').textContent, /new\.png/);
	assert.equal(page.shown('remove-all'), true);
});

test('the files of an edited message which come late count with those which were chosen before', async () => {
	const late = lateAnswer();
	const page = await form({ messageId: 5, files: late.answer, options: { 'com_kunena.kunena_upload_files_maxfiles': 3 } });

	page.upload(9, 'new.png');
	late.send([1, 2].map((id) => ({ id, name: `${id}.png`, path: `/${id}` })));
	await settle();
	assert.equal(page.byId('files').children.length, 3);
	assert.equal(page.choose('fourth.png'), false);
});
