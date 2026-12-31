/**
 * Kunena Component
 *
 * The BBCode of CKEditor 5 (editor/ckeditor5/src/bbcode.js): a message comes back from the editor as it was written, for every tag
 * which the editor shows as formatted text, and every other tag stays as its text.
 *
 * Run: node --test tests/Js
 * With the messages of a site as well: KUNENA_BBCODE_CORPUS=/path/to/corpus.json node --test tests/Js
 * (a JSON list of {"source", "bbcode"}).
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { bbcodeToHtml, htmlToBbcode } from '../../../editor/ckeditor5/src/bbcode.js';

const roundTrip = (bbcode, options) => htmlToBbcode(bbcodeToHtml(bbcode, options));

/** As the editor reads HTML: every white space outside of code is one space. */
const collapsed = (html) => html.split(/(<pre[\s\S]*?<\/pre>)/).map((part) => (part.startsWith('<pre') ? part : part.replace(/[ \n\t\r]+/g, ' '))).join('');

test('a block tag inside a line keeps its lines and its indent', () => {
	[
		'[list]\n[*]one\n[*]two\n\nText after\nmore',
		'[list]\n[*]use a[i] here\n[*]second\n[/list]\nPara 1\n\nPara 2\nlast',
		'[b]Example:\n[code]\nif (a) {\n    b();\n}\n[/code][/b]',
		'[color=red]a\n[quote]one\ntwo[/quote][/color]',
	].forEach((bbcode) => {
		const back = htmlToBbcode(collapsed(bbcodeToHtml(bbcode)));

		assert.equal(back.split('\n').length, bbcode.split('\n').length, back);
		assert.equal(back.replace(/\[\/?[a-z*]+[^\]]*\]/g, ''), bbcode.replace(/\[\/?[a-z*]+[^\]]*\]/g, ''));
	});
});

const same = [
	['plain text', 'Hello world'],
	['lines and an empty line', 'one\ntwo\n\nfour'],
	['bold, italic, underline, strike', '[b]b[/b] [i]i[/i] [u]u[/u] [s]s[/s]'],
	['nested inline tags', '[b]bold [i]both[/i][/b]'],
	['subscript and superscript', 'H[sub]2[/sub]O and x[sup]2[/sup]'],
	['color', '[color=#ff0000]red[/color] and [color=blue]blue[/color]'],
	['the sizes of Kunena', '[size=1]a[/size] [size=3]b[/size] [size=6]c[/size]'],
	['the largest size of Kunena', '[size=7]d[/size]'],
	['a size of CSS', '[size=14px]d[/size]'],
	['a link with a text', '[url=https://example.org]the site[/url]'],
	['a link without a text', '[url]https://example.org/a?b=1&c=2[/url]'],
	['a link in a new window', '[url=https://example.org target=_blank]text[/url]'],
	['any target value', '[url=https://example.org target=_new]text[/url]'],
	['an e-mail with a text', '[email=a@example.org]write to me[/email]'],
	['an e-mail without a text', '[email]a@example.org[/email]'],
	['an image', '[img]https://example.org/f.png[/img]'],
	['an image with a size', '[img size=200]https://example.org/a.png[/img]'],
	['an image with two sizes', '[img size=200x100]https://example.org/b.png[/img]'],
	['an image with an alt text', '[img alt=my words]https://example.org/c.png[/img]'],
	['an image with all parameters', '[img size=150 alt=photo float=left]https://example.org/e.png[/img]'],
	['a quote', '[quote]said[/quote]'],
	['a quote with an author', '[quote="Jane" post=12]said[/quote]'],
	['a quote with lines', '[quote]one\ntwo[/quote]'],
	['a code block', '[code]\n  one <two> & "three"\n[/code]'],
	['a code block with a language', '[code=php]\n\t$a = 1; // :P\n[/code]'],
	['a code block with type', '[code type=php]\n  [i]x[/i] :)\n[/code]'],
	['a code block with a hyphen in its language', '[code type=php-brief]\n$a = 1;\n[/code]'],
	['a list', '[list]\n[*]one\n[*]two\n[/list]'],
	['a numbered list', '[list=1]\n[*]one\n[*]two\n[/list]'],
	['a list with letters', '[list=a]\n[*]one\n[/list]'],
	...['A', 'i', 'I', '01', 'circle', 'disc', 'square'].map((type) => [`a list of the kind ${type}`, `[list=${type}]\n[*]one\n[/list]`]),
	['a table', '[table]\n[tr][td]a[/td][td][b]b[/b][/td][/tr]\n[tr][td]c[/td][td][/td][/tr]\n[/table]'],
	['a table with a heading row', '[table]\n[tr][th]a[/th][th]b[/th][/tr]\n[tr][td]c[/td][td]d[/td][/tr]\n[/table]'],
	['a table with a heading column', '[table]\n[tr][th]a[/th][td]b[/td][/tr]\n[tr][th]c[/th][td]d[/td][/tr]\n[/table]'],
	['lines and a list in a cell', '[table]\n[tr][td]one\ntwo[/td][td][list]\n[*]x\n[/list][/td][/tr]\n[/table]'],
	['a table in a cell', '[table]\n[tr][td][table]\n[tr][td]in[/td][/tr]\n[/table][/td][/tr]\n[/table]'],
	['text around a table', 'before\n[table]\n[tr][td]a[/td][/tr]\n[/table]\nafter'],
	['a table which is not closed', '[table][tr][td]a[/td][/tr]'],
	['a table with cells which are not closed', '[table][tr][td]a[td]b[/tr][/table]'],
	['a table with text between its rows', '[table]intro[tr][td][b]a[/b][/td][/tr][/table]'],
	['a table with a heading in the middle', '[table][tr][td]a[/td][th]b[/th][/tr][/table]'],
	['a table with a parameter', '[table class=x][tr][td]a[/td][/tr][/table]'],
	['a table without cells', '[table][/table] [table][tr][/tr][/table]'],
	['a centered table', '[center][table][tr][td]a[/td][/tr][/table][/center]'],
	['cells without a table', '[td]a[/td] [tr]b[/tr] [th]c[/th]'],
	['centered text', '[center]middle[/center]'],
	['right aligned lines', '[right]one\ntwo[/right]'],
	['text around a quote', 'before\n[quote]in[/quote]\nafter'],
	['a tag of Kunena which the editor does not show', '[spoiler]hidden[/spoiler] [video]https://youtu.be/x[/video]'],
	['a mention', '[mention=12]Jane[/mention] hello'],
	['a tag which is not closed', '[b]open and [i]closed[/i]'],
	['a closing tag alone', 'text[/b] more'],
	['brackets in the text', 'array[0] = [1, 2]'],
	['HTML in the text', '<script>alert(1)</script> & "quotes"'],
];

for (const [name, bbcode] of same) {
	test(`round trip: ${name}`, () => {
		assert.equal(roundTrip(bbcode), bbcode);
	});
}

test('the editor gets a style of a list which it knows, and gives one back as BBCode', () => {
	// CKEditor calls the letters lower-latin; a list with lower-alpha lost its style when it was loaded.
	assert.match(bbcodeToHtml('[list=a]\n[*]one\n[/list]'), /<ol style="list-style-type:lower-latin">/);
	assert.match(bbcodeToHtml('[list=circle]\n[*]one\n[/list]'), /<ul style="list-style-type:circle">/);

	for (const [style, type] of [['lower-latin', 'a'], ['upper-latin', 'A'], ['lower-alpha', 'a'], ['upper-alpha', 'A'], ['unknown', '1']]) {
		assert.equal(htmlToBbcode(`<ol style="list-style-type:${style};"><li>one</li></ol>`), `[list=${type}]\n[*]one\n[/list]`);
	}

	assert.equal(htmlToBbcode('<ul style="list-style-type:square;"><li>one</li></ul>'), '[list=square]\n[*]one\n[/list]');
	assert.equal(htmlToBbcode('<ul style="list-style-type:decimal;"><li>one</li></ul>'), '[list]\n[*]one\n[/list]');
});

test('a bracket in the address of a link does not end the tag', () => {
	assert.equal(htmlToBbcode('<p><a href="https://example.org/?f[]=1&amp;b=2">text</a></p>'), '[url=https://example.org/?f%5B%5D=1&b=2]text[/url]');
	assert.equal(htmlToBbcode('<p><a href="https://example.org/?f[]=1">https://example.org/?f[]=1</a></p>'), '[url]https://example.org/?f%5B%5D=1[/url]');
});

test('the size which was dragged in the editor takes the place of the one of the message', () => {
	const image = (attributes) => htmlToBbcode(`<p><img src="https://example.org/a.png" ${attributes}></p>`);

	assert.equal(image('width="200" style="width:120px;"'), '[img size=120]https://example.org/a.png[/img]');
	assert.equal(image('style="width:120.4px;"'), '[img size=120]https://example.org/a.png[/img]');
	assert.equal(image('width="200"'), '[img size=200]https://example.org/a.png[/img]');
});

test('the code block is shown as written, no tag or smiley inside is converted', () => {
	const html = bbcodeToHtml('[code=php]\necho "[b]bold[/b]"; // <img src=x onerror="x()"> :D\n[/code]');

	assert.match(html, /^<pre data-kunena-code="equals"><code class="language-php">/);
	assert.ok(!html.includes('<strong>'));
	assert.ok(!html.includes('<img'));
	assert.ok(html.includes('&lt;img src=x onerror=&quot;x()&quot;&gt;'));
});

test('the parameters of an image cannot break out of their attribute', () => {
	const html = bbcodeToHtml('[img size=200 alt="><svg onload=window.kunenaXss=1>]https://example.org/a.png[/img]');

	assert.ok(!html.includes('<svg'));
	assert.equal(roundTrip('[img size=200 alt="><svg onload=x>]https://example.org/a.png[/img]'), '[img size=200 alt="><svg onload=x>]https://example.org/a.png[/img]');
});

test('a link which opens in a new window has the target of the editor', () => {
	assert.equal(bbcodeToHtml('[url=https://example.org target=_blank]t[/url]'), '<p><a href="https://example.org" target="_blank" data-kunena-target="_blank">t</a></p>');
});

test('the size of an image which was changed in the editor is written back', () => {
	assert.equal(htmlToBbcode('<p><img src="https://example.org/a.png" width="300" data-kunena-params="size=200 alt=x"></p>'), '[img size=300 alt=x]https://example.org/a.png[/img]');
	assert.equal(htmlToBbcode('<p><img src="https://example.org/a.png" width="120"></p>'), '[img size=120]https://example.org/a.png[/img]');
});

test('the e-mail in quotes (as SCEditor writes it) is read', () => {
	assert.equal(roundTrip('[email="a@example.org"]text[/email]'), '[email=a@example.org]text[/email]');
});

test('an e-mail link made without a text (its href as the text) is written without a text', () => {
	assert.equal(htmlToBbcode('<p><a href="mailto:a@example.org">mailto:a@example.org</a></p>'), '[email]a@example.org[/email]');
});

test('an emoticon points to the emoticons of this site', () => {
	const html = bbcodeToHtml('[img]https://old.example.org/sub/media/kunena/emoticons/smile.png[/img]', { smileyPath: '/media/kunena/emoticons/' });

	assert.equal(html, '<p><img src="/media/kunena/emoticons/smile.png"></p>');
});

test('the formatting of the editor becomes BBCode', () => {
	assert.equal(htmlToBbcode('<p><strong>a</strong> <i>b</i> <s>c</s> <sub>d</sub> <sup>e</sup></p>'), '[b]a[/b] [i]b[/i] [s]c[/s] [sub]d[/sub] [sup]e[/sup]');
	assert.equal(htmlToBbcode('<p><span style="font-size:1.8em">big</span></p>'), '[size=6]big[/size]');
	assert.equal(htmlToBbcode('<p><span style="color:#00ff00">green</span></p>'), '[color=#00ff00]green[/color]');
	assert.equal(htmlToBbcode('<p style="text-align:center;">a</p><p style="text-align:center;">b</p><p>c</p>'), '[center]a\nb[/center]\nc');
	assert.equal(htmlToBbcode('<ol style="list-style-type:upper-alpha;"><li>x</li></ol>'), '[list=A]\n[*]x\n[/list]');
	assert.equal(htmlToBbcode('<p>a&nbsp;b &amp; c &lt;d&gt;</p>'), 'a b & c <d>');
	assert.equal(htmlToBbcode('<p>one<br>two</p><p>&nbsp;</p><p>four</p>'), 'one\ntwo\n\nfour');
});

test('the text before the first item of a list is kept (before the list)', () => {
	// Only the items were written: the text was lost at the first save of the message.
	assert.equal(roundTrip('[list]Intro[*]a[*]b[/list]'), 'Intro\n[list]\n[*]a\n[*]b\n[/list]');
});

test('an e-mail address with a % which is no escape is kept as it is written', () => {
	// decodeURIComponent() threw: the editor stopped converting, and the edits of the message were lost on submit.
	assert.equal(roundTrip('[email]a%b@example.org[/email]'), '[email]a%b@example.org[/email]');
});

test('a table is a table in the editor', () => {
	assert.equal(
		bbcodeToHtml('[table]\n [tr][th]a[/th][/tr]\n [tr][td]b[/td][/tr]\n[/table]'),
		'<table><thead><tr><th><p>a</p></th></tr></thead><tbody><tr><td><p>b</p></td></tr></tbody></table>',
	);
	assert.ok(!bbcodeToHtml('[table][tr][td]<img src=x onerror=x()>[/td][/tr][/table]').includes('<img'));
});

test('a table of the editor becomes BBCode, a joined cell is followed by empty ones', () => {
	assert.equal(
		htmlToBbcode('<figure class="table"><table><thead><tr><th>A</th><th>&nbsp;</th></tr></thead><tbody><tr><td><p>1</p><p>2</p></td><td><a href="https://example.org">x</a></td></tr></tbody></table></figure>'),
		'[table]\n[tr][th]A[/th][th][/th][/tr]\n[tr][td]1\n2[/td][td][url=https://example.org]x[/url][/td][/tr]\n[/table]',
	);
	assert.equal(
		htmlToBbcode('<table><tbody><tr><td colspan="2" rowspan="2">A</td><td>B</td></tr><tr><td>C</td></tr><tr><td>D</td><td>E</td><td>F</td></tr></tbody></table>'),
		'[table]\n[tr][td]A[/td][td][/td][td]B[/td][/tr]\n[tr][td][/td][td][/td][td]C[/td][/tr]\n[tr][td]D[/td][td]E[/td][td]F[/td][/tr]\n[/table]',
	);
	assert.equal(htmlToBbcode('<table><tbody></tbody></table>'), '');
});

test('the language of a code block in quotes stays (Kunena shows it with and without them)', () => {
	assert.equal(roundTrip('[code="css"]\na {}\n[/code]'), '[code=css]\na {}\n[/code]');
	assert.equal(roundTrip('[code type="css"]\na {}\n[/code]'), '[code type=css]\na {}\n[/code]');
});

test('a language which the editor does not know stays, unless another one is chosen', () => {
	const html = bbcodeToHtml('[code type=html4strict]\n<p>\n[/code]');

	assert.match(html, /language-html4strict/);
	assert.equal(htmlToBbcode(html.replace('language-html4strict', 'language-plaintext')), '[code type=html4strict]\n<p>\n[/code]');
	assert.equal(htmlToBbcode(html.replace('language-html4strict', 'language-css')), '[code type=css]\n<p>\n[/code]');
});

test('a code block of a language which becomes plain text in the editor loses its language', () => {
	const html = bbcodeToHtml('[code=php]\n$a;\n[/code]');

	assert.equal(htmlToBbcode(html.replace('language-php', 'language-plaintext')), '[code]\n$a;\n[/code]');
});

test('a code block ends where it was closed after a Turkish İ (two characters in lower case)', () => {
	assert.equal(roundTrip('İİ İstanbul\n[code]\nbreak;\n[/CODE]\nson'), 'İİ İstanbul\n[code]\nbreak;\n[/code]\nson');
});

test('the address of a link with a styled text is the text without the tags', () => {
	assert.equal(bbcodeToHtml('[url][size=4]www.example.org[/size][/url]').match(/href="([^"]*)"/)[1], 'www.example.org');
	assert.equal(roundTrip('[url][b]http://example.org[/b][/url]'), '[url=http://example.org][b]http://example.org[/b][/url]');
	assert.equal(roundTrip('[email][b]a@example.org[/b][/email]'), '[email=a@example.org][b]a@example.org[/b][/email]');
});

test('Windows line endings are read as line breaks', () => {
	assert.equal(roundTrip('one\r\ntwo'), 'one\ntwo');
});

const corpus = process.env.KUNENA_BBCODE_CORPUS;

// The white space which a WYSIWYG editor cannot keep: a non-breaking space is a space, and the spaces at the end of a line (and a
// line of spaces) are not shown, so they are not kept. Every other character and every tag must come back.
const visible = (text) => text
	.replace(/\r\n?/g, '\n')
	.replace(/ /g, ' ')
	.replace(/[ \t]+$/gm, '')
	// The spaces of a line which only closes a block ("  [/quote]") are at the end of the last line of the block.
	.replace(/^[ \t]+(?=\[\/(?:quote|list|code|left|center|right|justify)\])/gm, '')
	.replace(/\n+$/, '');

test('the messages of a site come back as they were written', { skip: !corpus && 'set KUNENA_BBCODE_CORPUS' }, () => {
	const failures = [];

	for (const { source, bbcode } of JSON.parse(readFileSync(corpus, 'utf8'))) {
		const expected = visible(bbcode);
		const actual = visible(roundTrip(bbcode));

		if (actual !== expected) {
			failures.push(`${source}\n--- written\n${expected}\n--- from the editor\n${actual}`);
		}
	}

	assert.deepEqual(failures, []);
});

test('a size of an old forum is shown as the forum shows it', () => {
	const styles = { 150: '1.2em', 200: '1.8em', 100: '1em', 85: '0.8em', 50: '0.6em', 20: '2.2em', '4.5': '1.2em', 7: '2.2em' };

	for (const [size, style] of Object.entries(styles)) {
		assert.match(bbcodeToHtml(`[size=${size}]x[/size]`), new RegExp(`font-size:${style.replace('.', '\\.')}" data-kunena-size="[1-7]"`), size);
	}

	// The editor keeps a size only when the attribute has one of its own sizes too.
	assert.equal(roundTrip('[size=150]x[/size]'), '[size=4]x[/size]');
	assert.equal(roundTrip('[size=20]x[/size]'), '[size=7]x[/size]');
});

test('a mail link with a subject stays a link, a telephone number is text', () => {
	assert.equal(roundTrip('[url=mailto:a@example.org?subject=Hello]Write[/url]'), '[url=mailto:a@example.org?subject=Hello]Write[/url]');
	assert.equal(htmlToBbcode('<p>Call <a href="tel:+3112345">12345</a></p>'), 'Call 12345');
});

test('an anchor and a link to a place in the pasted page are text', () => {
	assert.equal(htmlToBbcode('<p>Text <a id="n1">noted</a> <a href="#c">more</a> <a href="javascript:void(0)">x</a></p>'), 'Text noted more x');
	assert.equal(htmlToBbcode('<p><a href="/forum#c">here</a></p>'), '[url=/forum#c]here[/url]');
});

test('a tab at the start of a line keeps the indent', () => {
	assert.equal(htmlToBbcode(collapsed(bbcodeToHtml('- a\n\t- b\n\t\t- c'))), '- a\n    - b\n        - c');
	assert.equal(htmlToBbcode(collapsed(bbcodeToHtml('[code]\n\ta\n[/code]'))), '[code]\n\ta\n[/code]');
});

test('a colour of CSS which the forum refuses is left out, the others stay', () => {
	assert.equal(htmlToBbcode('<p><span style="color:var(--text)">x</span></p>'), 'x');
	assert.equal(htmlToBbcode('<p><span style="color:light-dark(#000, #fff)">x</span></p>'), 'x');
	assert.equal(htmlToBbcode('<p><span style="color:oklch(0.21 0.034 264.665)">x</span></p>'), '[color=oklch(0.21 0.034 264.665)]x[/color]');
	assert.equal(htmlToBbcode('<p><span style="color:hsl(0, 75%, 60%)">x</span></p>'), '[color=hsl(0, 75%, 60%)]x[/color]');
});

test('a list without [*] stays as it was written', () => {
	['[list][li]a[/li][li]b[/li][/list]', '[list=1]\n[li]a[/li]\n[/list]', 'x [list]text[/list] y'].forEach((bbcode) => assert.equal(roundTrip(bbcode), bbcode));
	assert.equal(roundTrip('[list][*]a[/list]').includes('[list]'), true);
});

test('the tags in inline code, a terminal and a tableau are its text', () => {
	[
		'[icode]use [b][/b] and [u][/u] for bold[/icode] and [b]bold[/b]',
		'[icode][url=#a]x[/url][/icode]',
		'[terminal][code]x[/code][/terminal]',
		'[tableau][list][*]a[/tableau]',
		'[icode] is not closed, [b]bold[/b]',
	].forEach((bbcode) => assert.equal(roundTrip(bbcode), bbcode));
});

test('a colour with spaces keeps its numbers apart', () => {
	// As the editor reads it: without any space.
	const edited = (html) => html.replace(/color:[^"]*/g, (style) => style.replace(/\s/g, ''));

	['rgb(1 2 3)', 'hsl(0 75% 60%)', 'oklch(0.6 0.2 29)'].forEach((color) => {
		assert.equal(htmlToBbcode(edited(bbcodeToHtml(`[color=${color}]x[/color]`))), `[color=${color}]x[/color]`);
	});
	assert.equal(htmlToBbcode(edited(bbcodeToHtml('[color=rgb(1 2 3 / 50%)]x[/color]'))), '[color=rgb(1 2 3/50%)]x[/color]');
	assert.equal(htmlToBbcode(edited(bbcodeToHtml('[color=rgb(1, 2, 3)]x[/color]'))), '[color=rgb(1,2,3)]x[/color]');
});

test('a list, a quote and code keep the alignment around them', () => {
	[
		'[center][list]\n[*]a\n[/list][/center]',
		'[center]a[quote]q[/quote]b[/center]',
		'[right][b]a[/b][code]x[/code][/right]',
		'[center]a[/center]\n[quote][center]b[/center][/quote]',
	].forEach((bbcode) => {
		const back = roundTrip(bbcode);

		assert.equal(back.replace(/\n/g, ''), bbcode.replace(/\n/g, ''));
		assert.equal(roundTrip(back), back);
	});
});
