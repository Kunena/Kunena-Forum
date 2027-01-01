/**
 * The BBCode of SCEditor (src/media/kunena/core/js/dev/sceditor/bbcode.js) with the changes of Kunena: its functions, taken out of the
 * script. Run: npm run test:js
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const code = readFileSync(new URL('../../../src/media/kunena/core/js/dev/sceditor/bbcode.js', import.meta.url), 'utf8').replace(/\r/g, '');

test('a mail link with a subject stays a link', () => {
	const source = code.match(/\n\t\turl: \{[\s\S]*?format: (function \(element, content\) \{[\s\S]*?\n\t{3}\}),/)[1];
	const format = new Function('attr', 'encodeUrlBrackets', `return ${source};`)((element, name) => element[name], (url) => url);

	assert.equal(format({ href: 'mailto:a@example.org' }, 'a'), '[email="a@example.org"]a[/email]');
	assert.equal(format({ href: 'mailto:a@example.org?subject=Hello' }, 'Write'), '[url=mailto:a@example.org?subject=Hello]Write[/url]');
	assert.equal(format({ href: '#chapter' }, 'Chapter'), 'Chapter');
	assert.equal(format({ href: 'tel:+3112345' }, 'Call'), 'Call');
	assert.equal(format({ href: 'sms:+3112345' }, 'Text us'), 'Text us');
});

test('a tab is four spaces, but not in code', () => {
	const source = code.match(/\n\t\tfunction convertToHTML\([\s\S]*?\n\t\t\}\n/)[0];
	const handlers = { code: { html: (token, attrs, content) => `<code>${content}</code>`, isInline: false } };
	const convert = new Function('TOKEN_OPEN', 'TOKEN_NEWLINE', 'bbcodeHandlers', 'isFunction', 'escapeEntities', 'base', `${source}\nreturn convertToHTML;`)(
		'open', 'newline', handlers, (value) => typeof value === 'function', (text) => text, {},
	);
	const text = { type: 'content', val: '\t- b' };

	assert.equal(convert([{ ...text }], true), '<div>    - b</div>\n');
	assert.match(convert([{ type: 'open', name: 'code', attrs: {}, children: [{ ...text }] }], true), /<code>\t- b/);
});

test('the spaces of an indent come back as they were', () => {
	const editorCode = readFileSync(new URL('../../../src/media/kunena/core/js/dev/sceditor/sceditor.js', import.meta.url), 'utf8').replace(/\r/g, '');
	const entities = new Function(`${editorCode.match(/\n\tfunction entities\([\s\S]*?\n\t\}\n/)[0]}\nreturn entities;`)();
	const source = code.match(/\n\t\tfunction normalSpaces\([\s\S]*?\n\t\t\}\n/)?.[0] ?? 'function normalSpaces(text) { return text; }';
	const normalSpaces = new Function(`${source}\nreturn normalSpaces;`)();
	// As the browser reads it: spaces in a row are one, the no-break ones stay.
	const shown = (html) => html.replace(/ +/g, ' ').replaceAll('&nbsp;', '\u00a0');

	assert.match(code, /bbcode = normalSpaces\(parser\.toBBCode\(bbcode, true\)\);/);

	for (const text of ['x  y', 'if x:   y', '    y = 1', '     - b', 'Quoi\u00a0?']) {
		assert.equal(normalSpaces(shown(entities(text))), text);
	}
});

test('[*] is an item in a list only', () => {
	const escape = (text) => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;');
	const editor = {
		escapeEntities: escape, escapeUriScheme: (url) => url, dom: { css() {}, attr() {}, is() {} }, command: { get: () => ({}), set() {} }, formats: {},
		utils: {
			extend: (...objects) => Object.assign(...objects.filter((object) => typeof object !== 'boolean')),
			each: (object, use) => Object.entries(object).forEach(([key, value]) => use(key, value)),
			isEmptyObject: (object) => !Object.keys(object).length,
		},
	};
	new Function('sceditor', code)(editor);
	const html = (text) => new editor.BBCodeParser({}).toHTML(text);

	assert.doesNotMatch(html('Press [*] to talk'), /<li/);
	assert.match(html('Press [*] to talk'), /Press \[\*\] to talk/);
	assert.doesNotMatch(html('[terminal]\n[*] Started\n[*] Sent\n[/terminal]'), /<li/);
	assert.equal(html('[list][*]a[*]b[/list]').match(/<li/g).length, 2);
	assert.equal(html('[list][*]a [b][*]b[/b][/list]').match(/<li/g).length, 2);
});

test('a table over several lines has no empty lines in it', () => {
	const editor = {
		escapeEntities: (text) => text, escapeUriScheme: (url) => url, dom: { css() {}, attr() {}, is() {} }, command: { get: () => ({}), set() {} }, formats: {},
		utils: {
			extend: (...objects) => Object.assign(...objects.filter((object) => typeof object !== 'boolean')),
			each: (object, use) => Object.entries(object).forEach(([key, value]) => use(key, value)),
			isEmptyObject: (object) => !Object.keys(object).length,
		},
	};
	new Function('sceditor', code)(editor);

	const html = new editor.BBCodeParser({}).toHTML('text\n\n[table]\n[tr]\n[td]a[/td][td]b[/td]\n[/tr]\n[/table]\nafter');

	assert.doesNotMatch(html.match(/<table>[\s\S]*?<td>/)[0], /<br/);
});

test('an image which is not loaded keeps its size, and its text the quotes', () => {
	const source = code.match(/\n\t\timg: (\{[\s\S]*?\n\t\t\}),\n/)[1];
	const escape = (text) => String(text).replace(/&/g, '&amp;').replace(/"/g, '&#34;');
	const image = new Function('attr', 'EMOTICON_DATA_ATTR', 'dom', 'escapeEntities', 'escapeUriScheme', 'QuoteType', `return ${source};`)(
		(element, name) => element[name], 'data-sceditor-emoticon', { width: () => 0, height: () => 0 }, escape, (url) => url, {},
	);

	assert.equal(image.html({}, { size: '100', alt: 'My "big" cat' }, 'https://example.org/x.png'), '<img width="100" alt="My &#34;big&#34; cat" src="https://example.org/x.png" />');
	assert.equal(image.format({ width: '100', src: 'https://example.org/x.png', complete: false, style: {} }, ''), '[img size=100]https://example.org/x.png[/img]');
	// Nor is it another text when it is loaded: the post was a changed one.
	assert.equal(image.format({ width: '100', src: 'https://example.org/x.png', complete: true, style: {} }, ''), '[img size=100]https://example.org/x.png[/img]');
	// Made smaller in the editor, and with both sizes: the size as it is shown.
	assert.match(image.format({ width: '100', src: 'x.png', complete: true, style: { width: '50px' } }, ''), /size=0x0/);
	assert.match(image.format({ width: '100', height: '50', src: 'x.png', complete: false, style: {} }, ''), /size=0x0/);
});

test('the end of the load of the page keeps what was typed before it', () => {
	const editorCode = readFileSync(new URL('../../../src/media/kunena/core/js/dev/sceditor/sceditor.js', import.meta.url), 'utf8').replace(/\r/g, '');
	const name = editorCode.match(/on\(window, 'pageshow', (\w+)\)/)[1];
	const handler = editorCode.match(new RegExp(`\\n\\t\\t${name} = (function \\([\\s\\S]*?\\n\\t\\t\\});`))[1];
	const shown = (textarea, persisted = false) => {
		let text = 'typed';
		new Function('base', 'original', 'savedValue', `return ${handler};`)({ val: (value) => { text = value; } }, { value: textarea }, 'from the server')({ persisted });

		return text;
	};

	assert.equal(shown('from the server'), 'typed');
	assert.equal(shown('put back by the browser'), 'put back by the browser');
	assert.equal(shown('kept with the page', true), 'kept with the page');
});

test('undo tells the page that the text changed', () => {
	for (const folder of ['dev/sceditor', 'sceditor']) {
		const undoCode = readFileSync(new URL(`../../../src/media/kunena/core/js/${folder}/undo.js`, import.meta.url), 'utf8');
		const sceditor = { plugins: {}, utils: { extend: Object.assign } };
		const body = { innerHTML: 'Hello', addEventListener() {}, normalize() {} };
		let changes = 0;
		const editor = {
			commands: {}, addShortcut() {}, sourceMode: () => false, focus() {}, getBody: () => body, signalValueChanged() { changes += 1; },
			getRangeHelper: () => ({ selectedRange() {}, hasSelection: () => false, insertNode() {} }),
			getContentAreaContainer: () => ({ nextSibling: { addEventListener() {} } }),
		};

		new Function('sceditor', 'document', undoCode)(sceditor, { addEventListener() {} });
		const plugin = new sceditor.plugins.undo();
		plugin.init.call(editor);
		plugin.signalReady();
		body.innerHTML = '';
		plugin.signalInputEvent({ inputType: 'deleteByCut' });
		plugin.undo();

		assert.equal(body.innerHTML, 'Hello');
		assert.equal(changes, 1);
	}
});

test('the image dialog is empty when no image is selected', () => {
	const editorCode = readFileSync(new URL('../../../src/media/kunena/core/js/dev/sceditor/sceditor.js', import.meta.url), 'utf8').replace(/\r/g, '');
	const source = editorCode.match(/\n\t\thandleCommand = (function \(caller, cmd\) \{[\s\S]*?\n\t\t\});/)[1];
	const selected = [];
	const image = { tagName: 'IMG', src: 'a.png', width: 10, height: 20, style: { cssFloat: 'left' }, alt: 'A' };
	let focused = image;
	const editor = { contentWindow: { document: { querySelectorAll: () => ({ item: () => focused }) } } };
	const seen = [];
	const handle = new Function('base', 'wysiwygEditor', 'selected', 'isUndefined', 'isFunction', `return ${source};`)(
		{ inSourceMode: () => false }, editor, selected, (value) => value === undefined, (value) => typeof value === 'function',
	);
	const click = () => handle({ classList: { contains: (name) => name === 'sceditor-button-image' } }, { exec: () => seen.push(selected.url) });

	click();
	focused = null;
	click();

	assert.deepEqual(seen, ['a.png', '']);
	assert.equal(selected.alt, '');
});

test('the text of an image keeps its quotes', () => {
	const editorCode = readFileSync(new URL('../../../src/media/kunena/core/js/dev/sceditor/sceditor.js', import.meta.url), 'utf8').replace(/\r/g, '');
	const entities = editorCode.match(/\n\tfunction entities\([\s\S]*?\n\t\}\n/)[0];
	const source = editorCode.match(/exec: (function \(caller\) \{\s+var\teditor {2}= this;\s+defaultCmds\.image[\s\S]*?\n\t{3}\}),/)[1];
	const commands = { image: { _dropDown: (editor, caller, selected, use) => use('a.png', '', '', '', 'The "new" one') } };
	let html = '';
	new Function('defaultCmds', 'selected', `${entities}\nreturn ${source};`)(commands, []).call({ wysiwygEditorInsertHtml: (text) => { html = text; } }, null);

	assert.match(html, / alt="The &#34;new&#34; one" src="a\.png"/);
});

test('a colour which only the page of a pasted text knows is no tag', () => {
	const format = /\t\tcolor: \{\s+tags:[\s\S]*?format: (function \(elm, content\) \{[\s\S]*?\n\t\t\t\}),/.exec(readFileSync(new URL('../../../src/media/kunena/core/js/dev/sceditor/bbcode.js', import.meta.url), 'utf8'))[1];
	const colour = new Function('is', 'attr', 'css', '_normaliseColour', `return ${format}`)(() => false, () => '', () => '', (value) => value);

	assert.equal(colour({ style: { color: 'var(--text)' } }, 'x'), 'x');
	assert.equal(colour({ style: { color: 'red' } }, 'x'), '[color=red]x[/color]');
});

test('a bold or italic tag whose style says normal is no bold or italic text', () => {
	const format = (tag) => new Function(`return ${code.match(new RegExp(`\\n\\t\\t${tag}: \\{\\n[\\s\\S]*?format: ([\\s\\S]*?),\\n\\t\\t\\thtml:`))[1]};`)();
	const written = (tag, style) => {
		const use = format(tag);

		return typeof use === 'function' ? use({ style }, 'x') : use.replace('{0}', 'x');
	};

	// Google Docs puts everything it copies in <b style="font-weight:normal">.
	assert.equal(written('b', { fontWeight: 'normal' }), 'x');
	assert.equal(written('b', { fontWeight: '400' }), 'x');
	assert.equal(written('b', { fontWeight: '' }), '[b]x[/b]');
	assert.equal(written('b', { fontWeight: '700' }), '[b]x[/b]');
	assert.equal(written('i', { fontStyle: 'normal' }), 'x');
	assert.equal(written('i', { fontStyle: '' }), '[i]x[/i]');
});

test('the space between two formatted words stays with them', () => {
	const editorCode = readFileSync(new URL('../../../src/media/kunena/core/js/dev/sceditor/sceditor.js', import.meta.url), 'utf8').replace(/\r/g, '');
	const source = editorCode.match(/\n\tfunction wrapInlines\([\s\S]*?\n\t\}\n/)[0];
	const text = (nodeValue) => ({ nodeType: 3, nodeValue });
	const bold = (nodeValue) => ({ nodeType: 1, nodeValue: null, text: nodeValue });
	const wrapped = [];
	const wrap = new Function('traverse', 'isInline', 'is', 'createElement', 'insertBefore', 'appendChild', 'TEXT_NODE', `${source}\nreturn wrapInlines;`)(
		(body, use) => body.forEach(use), () => true, () => false, () => ({}), () => {}, (wrapper, node) => wrapped.push(node.nodeValue ?? node.text), 3,
	);

	wrap([text(' '), bold('two'), text(' '), bold('three')], {});

	assert.deepEqual(wrapped, ['two', ' ', 'three']);
});

/** The parser of the script, with as much of the editor as it needs. */
const toHtml = (text) => {
	const editor = {
		escapeEntities: (value) => String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;'), escapeUriScheme: (url) => url,
		dom: { css() {}, attr() {}, is() {} }, command: { get: () => ({}), set() {} }, formats: {},
		utils: {
			extend: (...objects) => Object.assign(...objects.filter((object) => typeof object !== 'boolean')),
			each: (object, use) => Object.entries(object).forEach(([key, value]) => use(key, value)),
			isEmptyObject: (object) => !Object.keys(object).length,
		},
	};
	new Function('sceditor', code)(editor);

	return new editor.BBCodeParser({}).toHTML(text);
};

test('the place of an image brings no HTML into the editor', () => {
	assert.match(toHtml('[img float=right]a.png[/img]'), /style="float:right;"/);
	assert.doesNotMatch(toHtml('[img float=\'left"><form action=//evil.test><p x="\']a.png[/img]'), /<form/);
	assert.doesNotMatch(toHtml('[img float=\'left;position:fixed\']a.png[/img]'), /position/);
});

test('the tags in inline code, a terminal and a tableau are its text', () => {
	for (const tag of ['icode', 'terminal', 'tableau']) {
		assert.ok(toHtml(`a [${tag}]use [b][/b] and [url=#a]x[/url][/${tag}] [i]b[/i]`).includes(`a [${tag}]use [b][/b] and [url=#a]x[/url][/${tag}] <em>b</em>`), toHtml(`a [${tag}]use [b][/b] and [url=#a]x[/url][/${tag}] [i]b[/i]`));
	}

	assert.ok(toHtml('[terminal=#fff]x[/terminal]').includes('[terminal=#fff]x[/terminal]'));
	assert.ok(toHtml('a [icode] b').includes('a [icode] b'));
	assert.ok(!toHtml('a [icode] b').includes('[/icode]'));
});

test('a list of [ol] keeps its kind', () => {
	assert.match(toHtml('[ol=A][li]a[/li][/ol]'), /<ol data-kunena-list="A" style="list-style-type:upper-alpha">/);
	assert.match(toHtml('[ul=circle][li]a[/li][/ul]'), /<ul data-kunena-list="circle"/);
	assert.match(toHtml('[ol][li]a[/li][/ol]'), /<ol>/);
	assert.match(toHtml('[ul][li]a[/li][/ul]'), /<ul>/);
	assert.match(toHtml('[list][li]a[/li][/list]'), /<ul>/);
});
