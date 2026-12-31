/**
 * Kunena Component
 *
 * The BBCode of Kunena for CKEditor 5, which has no BBCode of its own: the message (BBCode) is turned into the HTML of the editor when
 * it is loaded, and the HTML of the editor back into BBCode when it is saved.
 *
 * The tags which the editor shows as formatted text: b, i, u, s, sub, sup, color, size, left, center, right, justify, quote, code,
 * url, email, img, list, *, table, tr, th and td. Every other tag (spoiler, hide, video, map...) and every tag which is not closed stays in the editor
 * as its text, so it comes back as it was written. The parameters which the editor has no field for (the target of a link, the
 * parameters of an image, the form of a [code] tag, the author of a quote) are kept in data- attributes and written back.
 *
 * No DOM is used: the module also runs in Node, for its tests (tests/Js).
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 */

/** The languages of a code block which the editor offers: another one is kept as it was written. */
export const CODE_LANGUAGES = ['php', 'javascript', 'css', 'html', 'xml', 'sql', 'json', 'bash', 'python', 'java', 'c', 'cpp', 'csharp', 'ruby', 'go', 'yaml', 'ini', 'diff'];

const EDITOR_LANGUAGES = new Set(['plaintext', ...CODE_LANGUAGES]);

/** The sizes of Kunena ([size=1] to [size=7], layouts/bbcode/size of the templates): the editor drops the size of a text which it does not know. */
export const SIZES = { 1: '0.6em', 2: '0.8em', 3: '1em', 4: '1.2em', 5: '1.4em', 6: '1.8em', 7: '2.2em' };

/** The sizes of old forums ([size=150]) as the forum shows them (BBCodeTextTrait::DoSize()). */
const OLD_SIZES = { 200: 6, 150: 4, 100: 3, 85: 2, 50: 1 };

/**
 * A size as one of SIZES, as the layout of the forum takes it: the editor drops any other number, also in the attribute with the size, and
 * the text was normal after an edit.
 */
function knownSize(size) {
	const number = Math.floor(OLD_SIZES[size] ?? size);

	return Number.isNaN(number) ? size : Math.min(number < 1 ? 3 : number, 7);
}

/**
 * The styles of the lists of Kunena (BBCodeTextTrait::DoList()) with the names of CKEditor, which calls the letters lower-latin and
 * upper-latin. The first three are bullets ([list=circle]), not numbers.
 */
const LIST_STYLES = {
	disc: 'disc', circle: 'circle', square: 'square',
	1: 'decimal', '01': 'decimal-leading-zero', a: 'lower-latin', A: 'upper-latin', i: 'lower-roman', I: 'upper-roman',
};
const BULLETS = new Set(['disc', 'circle', 'square']);

const INLINE = { b: 'strong', i: 'i', u: 'u', s: 's', sub: 'sub', sup: 'sup' };
const ALIGN = { left: 'left', center: 'center', right: 'right', justify: 'justify' };
const KNOWN = new Set(['b', 'i', 'u', 's', 'sub', 'sup', 'color', 'size', 'left', 'center', 'right', 'justify', 'quote', 'code', 'url', 'email', 'img', 'list', '*', 'table', 'tr', 'th', 'td']);
/** The tags which stay as they are written, and whose text the forum shows as it is ("type" BBCODE_VERBATIM of KunenaBBCodeLibrary). */
const VERBATIM = new Set(['icode', 'terminal', 'tableau']);

export function escapeHtml(text) {
	return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

export function decodeEntities(text) {
	return String(text).replace(/&(#x[0-9a-f]+|#\d+|[a-z]+);/gi, (all, name) => {
		if (name[0] === '#') {
			const code = name[1] === 'x' || name[1] === 'X' ? parseInt(name.slice(2), 16) : parseInt(name.slice(1), 10);

			return Number.isFinite(code) ? String.fromCodePoint(code) : all;
		}

		return { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ' }[name.toLowerCase()] ?? all;
	});
}

/* ------------------------------------------------------------------------------------------------------------------------------
 * BBCode -> HTML
 * ---------------------------------------------------------------------------------------------------------------------------- */

/**
 * The tokens of a message: text, and tags ({tag, close, param, raw}).
 */
function tokenize(bbcode) {
	const tokens = [];
	const pattern = /\[(\/?)([a-zA-Z]+|\*)((?:=|\s)[^\]\[]*)?\]/g;
	let last = 0;
	let match;

	while ((match = pattern.exec(bbcode)) !== null) {
		const tag = match[2].toLowerCase();

		if (!KNOWN.has(tag)) {
			// The tags in inline code, a terminal or a tableau are its text: "[icode]use [b][/b][/icode]" came back without them.
			if (VERBATIM.has(tag) && match[1] !== '/') {
				const length = bbcode.slice(pattern.lastIndex).search(new RegExp(`\\[/${tag}\\]`, 'i'));

				if (length >= 0) {
					pattern.lastIndex += length;
				}
			}

			continue;
		}

		if (match.index > last) {
			tokens.push({ text: bbcode.slice(last, match.index) });
		}

		tokens.push({ tag, close: match[1] === '/', param: match[3] ?? '', raw: match[0] });
		last = pattern.lastIndex;

		// The text of a code block is not BBCode: up to its closing tag, as it is.
		if (tag === 'code' && match[1] !== '/') {
			// No toLowerCase(): it makes two characters of a Turkish İ, and every place after it is wrong.
			const length = bbcode.slice(last).search(/\[\/code\]/i);
			const end = length < 0 ? -1 : last + length;

			if (end !== -1) {
				tokens.push({ text: bbcode.slice(last, end), verbatim: true });
				tokens.push({ tag: 'code', close: true, param: '', raw: bbcode.slice(end, end + 7) });
				last = end + 7;
				pattern.lastIndex = last;
			}
		}
	}

	if (last < bbcode.length) {
		tokens.push({ text: bbcode.slice(last) });
	}

	return tokens;
}

/**
 * A tree of the tokens: a tag which is not closed, or closed in the wrong place, becomes its text again.
 */
function parse(tokens) {
	const root = { tag: 'root', children: [] };
	const stack = [root];

	for (const token of tokens) {
		const top = stack[stack.length - 1];

		if (token.text !== undefined) {
			top.children.push(token);
			continue;
		}

		if (token.tag === '*') {
			// A list item ends at the next item or at the end of its list.
			if (top.tag === '*') {
				stack.pop();
			}

			const parent = stack[stack.length - 1];

			if (parent.tag !== 'list' || token.close) {
				parent.children.push({ text: token.raw });
				continue;
			}

			const item = { tag: '*', param: '', raw: token.raw, children: [] };
			parent.children.push(item);
			stack.push(item);
			continue;
		}

		if (!token.close) {
			const node = { tag: token.tag, param: token.param, raw: token.raw, children: [] };
			top.children.push(node);
			stack.push(node);
			continue;
		}

		// A closing tag: the open tag of the same name, the items of a list end with it.
		let depth = stack.length - 1;

		if (stack[depth].tag === '*' && token.tag === 'list') {
			depth--;
		}

		if (stack[depth].tag === token.tag) {
			stack[depth].closed = true;
			stack[depth].closeRaw = token.raw;
			stack.length = depth;
		} else {
			top.children.push({ text: token.raw });
		}
	}

	return unclosed(root);
}

/** The rows of a table, or the cells of a row: without the white space between them, null when there is anything else. */
function parts(node, tags) {
	const found = node.children.filter((child) => child.text === undefined || child.text.trim() !== '');

	return found.length && found.every((child) => tags.includes(child.tag) && child.closed && !child.param) ? found : null;
}

/**
 * The rows of a table (lists of cells) and the number of its heading rows, or null when the editor cannot show the table as it is
 * written: a tag which is not closed, a parameter, text between the cells, a heading in the middle. Such a table stays text.
 */
function tableOf(node) {
	const rows = node.param ? null : parts(node, ['tr'])?.map((row) => parts(row, ['th', 'td']));

	if (!rows || rows.includes(null)) {
		return null;
	}

	const isHead = (cell) => cell.tag === 'th';
	const firstBody = rows.findIndex((cells) => !cells.every(isHead));
	const headings = firstBody < 0 ? rows.length : firstBody;
	const body = rows.slice(headings);
	// The heading columns of the editor: the same number of first cells in every row.
	const columns = body.length ? body[0].findIndex((cell) => !isHead(cell)) : 0;

	return body.every((cells) => cells.every((cell, index) => isHead(cell) === index < columns)) ? { rows, headings } : null;
}

/** Is there a list, a quote or code in this tag, at any depth? */
function hasUnaligned(node) {
	return node.children.some((child) => child.text === undefined && (child.closed && ['list', 'quote', 'code'].includes(child.tag) || hasUnaligned(child)));
}

const TABLE_PARTS = { tr: 'table', th: 'tr', td: 'tr' };

/**
 * The tags which were not closed are text again: their opening tag, then their children. So are the tags of a table which the editor
 * cannot show (an aligned one too: a table of the editor has no alignment), cells without a table, and a list without [*] (its items are [li]:
 * the edit of a post took [list] away), and an alignment around a list, a quote or code, which have none in the editor: they came back
 * without it.
 */
function unclosed(node, aligned = false) {
	const children = [];

	for (const child of node.children) {
		const inAlign = aligned || ALIGN[child.tag] !== undefined;

		if (child.text !== undefined) {
			children.push(child);
		} else if (child.closed && (child.tag === 'table' ? aligned || !tableOf(child) : TABLE_PARTS[child.tag] && TABLE_PARTS[child.tag] !== node.tag
			|| child.tag === 'list' && !child.children.some((item) => item.tag === '*') || ALIGN[child.tag] && hasUnaligned(child))) {
			children.push({ text: child.raw }, ...unclosed({ ...child, tag: '' }, aligned).children, { text: child.closeRaw });
		} else if (child.closed || child.tag === '*') {
			children.push(unclosed(child, inAlign));
		} else {
			children.push({ text: child.raw }, ...unclosed({ ...child, tag: '' }, aligned).children);
		}
	}

	return { ...node, children };
}

/** The value of a parameter: [tag=value] or [tag="value"]. */
function mainParam(param) {
	const value = param.startsWith('=') ? param.slice(1).trim() : '';

	return value.replace(/^"(.*)"$/s, '$1').replace(/^'(.*)'$/s, '$1');
}

function textOf(node) {
	return node.children.map((child) => (child.text !== undefined ? child.text : child.raw + textOf(child) + (child.closeRaw ?? ''))).join('');
}

/**
 * The address of a link without a parameter: its text without the tags in it ([url][size=4]www.example.org[/size][/url]).
 */
function addressOf(node) {
	return node.children.map((child) => child.text ?? addressOf(child)).join('');
}

/**
 * The spaces which HTML would join or drop (the editor shows HTML): a space at the start of a line and every space after another
 * one are non-breaking spaces, which become spaces again in the BBCode (an indented list, a table of Markdown keep their columns). A tab is
 * four spaces: the code and the nested lists of Markdown lost their indent.
 */
export function keepSpaces(text) {
	return text.replace(/\t/g, '    ').replace(/(^|\n) /g, '$1 ').replace(/ {2,}/g, (spaces) => ' ' + ' '.repeat(spaces.length - 1));
}

/** The source of an emoticon at the address of the emoticons of this site (the message keeps the address of the site where it was written). */
function emoticonSource(src, smileyPath) {
	const match = /^(?:https?:\/\/[^/]+)?(?:\/[^?#]*)?\/media\/kunena\/emoticons\/([^/?#]+)$/i.exec(src);

	return match && smileyPath ? smileyPath + match[1] : src;
}

/**
 * A colour for the editor, which takes every space out of it: rgb(1 2 3) became rgb(123), which the forum refuses. An empty comment of CSS
 * keeps the numbers apart; spanBbcode() makes it a space again.
 */
function colorCss(color) {
	return color.includes('(') ? color.replace(/([^\s,(/])\s+(?=[^\s,)/])/g, '$1/**/') : color;
}

/**
 * The HTML of the inline content of a node (text, inline tags, links, images). A line break is a <br>.
 */
function inlineHtml(nodes, options) {
	const linesHtml = (text) => escapeHtml(keepSpaces(text)).replace(/\n/g, '<br>');
	let html = '';

	for (const node of nodes) {
		if (node.text !== undefined) {
			html += linesHtml(node.text);
			continue;
		}

		const inner = () => inlineHtml(node.children, options);

		if (INLINE[node.tag]) {
			html += `<${INLINE[node.tag]}>${inner()}</${INLINE[node.tag]}>`;
		} else if (node.tag === 'color') {
			html += `<span style="color:${escapeHtml(colorCss(mainParam(node.param)))}">${inner()}</span>`;
		} else if (node.tag === 'size') {
			const size = mainParam(node.param);
			html += `<span style="font-size:${escapeHtml(SIZES[knownSize(size)] ?? size)}" data-kunena-size="${escapeHtml(knownSize(size))}">${inner()}</span>`;
		} else if (node.tag === 'url') {
			html += linkHtml(node, options);
		} else if (node.tag === 'email') {
			const address = mainParam(node.param) || addressOf(node);
			const text = mainParam(node.param) || node.children.some((child) => child.tag) ? inner() : escapeHtml(address);
			html += `<a href="mailto:${escapeHtml(address)}">${text}</a>`;
		} else if (node.tag === 'img') {
			const src = emoticonSource(textOf(node).trim(), options.smileyPath);
			const params = node.param.trim();
			const width = /(?:^|\s)size=(\d+)/.exec(params);
			const attrs = [`src="${escapeHtml(src)}"`];

			if (width) {
				attrs.push(`width="${width[1]}"`);
			}

			if (params) {
				attrs.push(`data-kunena-params="${escapeHtml(params)}"`);
			}

			html += `<img ${attrs.join(' ')}>`;
		} else {
			// A block tag inside a line (a quote in a list item...): its text, with its lines. The editor joins the lines of HTML: after an edit a
			// post with a list without [/list], or with code in bold text, was one line.
			html += linesHtml(node.raw + textOf(node) + (node.closeRaw ?? ''));
		}
	}

	return html;
}

function linkHtml(node, options) {
	const param = node.param.startsWith('=') ? node.param.slice(1) : '';
	const target = /\s+target=(\S+)\s*$/.exec(param);
	const href = mainParam('=' + (target ? param.slice(0, target.index) : param)) || addressOf(node);
	const text = param || node.children.some((child) => child.tag) ? inlineHtml(node.children, options) : escapeHtml(href);
	const attrs = [`href="${escapeHtml(href)}"`];

	if (target) {
		attrs.push('target="_blank"', `data-kunena-target="${escapeHtml(target[1])}"`);
	}

	return `<a ${attrs.join(' ')}>${text}</a>`;
}

/**
 * The blocks of a list of nodes: paragraphs of the lines, quotes, code blocks, lists and aligned paragraphs.
 */
function blocksHtml(nodes, options, align = '') {
	let html = '';
	let line = [];
	const style = align ? ` style="text-align:${align}"` : '';

	const flush = (force) => {
		if (line.length || force) {
			const content = inlineHtml(line, options);
			html += `<p${style}>${content || '&nbsp;'}</p>`;
		}

		line = [];
	};

	let afterBlock = false;

	for (const node of nodes) {
		if (node.text !== undefined) {
			// The line break right after a block ends the line of the block.
			const parts = (afterBlock ? node.text.replace(/^\n/, '') : node.text).split('\n');
			afterBlock = false;

			parts.forEach((part, index) => {
				if (index > 0) {
					flush(true);
				}

				if (part !== '') {
					line.push({ text: part });
				}
			});
			continue;
		}

		if (['quote', 'code', 'list', 'table', ...Object.keys(ALIGN)].includes(node.tag)) {
			flush(false);
			html += blockHtml(node, options, align);
			afterBlock = true;
			continue;
		}

		afterBlock = false;
		line.push(node);
	}

	flush(false);

	return html;
}

function blockHtml(node, options, align) {
	if (node.tag === 'code') {
		const param = node.param;
		const language = (/^=\s*["']?([\w-]+)/.exec(param) ?? /type=["']?([\w-]+)/.exec(param) ?? [])[1] ?? 'plaintext';
		const form = param.startsWith('=') ? 'equals' : (param.trim() ? 'type' : 'none');
		const text = textOf(node).replace(/^\n/, '').replace(/\n$/, '');

		// The language as well: the editor makes plain text of a language which it does not know (html4strict).
		const written = EDITOR_LANGUAGES.has(language) ? form : `${form}:${language}`;

		return `<pre data-kunena-code="${written}"><code class="language-${escapeHtml(language)}">${escapeHtml(text)}</code></pre>`;
	}

	if (node.tag === 'quote') {
		// The parameter as it was written: [quote="Jane" post=12] or [quote Jane].
		const cite = node.param ? ` data-kunena-quote="${escapeHtml(node.param)}"` : '';

		return `<blockquote${cite}>${blocksHtml(trimBreaks(node.children), options) || '<p>&nbsp;</p>'}</blockquote>`;
	}

	if (node.tag === 'list') {
		const type = mainParam(node.param);
		const tag = type && !BULLETS.has(type) ? 'ol' : 'ul';
		const style = LIST_STYLES[type] ? ` style="list-style-type:${LIST_STYLES[type]}"` : '';
		const items = node.children.filter((child) => child.tag === '*');
		// The text before the first [*] ([list]Intro[*]a[/list]) is kept, as a paragraph before the list: only the items were
		// written, and the text was lost at the first save of the message.
		const first = node.children.findIndex((child) => child.tag === '*');
		const intro = first < 0 ? node.children : node.children.slice(0, first);
		const introHtml = intro.some((child) => child.text === undefined || child.text.trim() !== '') ? blocksHtml(trimBreaks(intro), options) : '';

		return `${introHtml}<${tag}${style}>${items.map((item) => `<li>${blocksHtml(trimBreaks(item.children), options) || '<p>&nbsp;</p>'}</li>`).join('')}</${tag}>`;
	}

	if (node.tag === 'table') {
		const { rows, headings } = tableOf(node);
		const rowHtml = (cells) => `<tr>${cells.map((cell) => `<${cell.tag}>${blocksHtml(trimBreaks(cell.children), options) || '<p>&nbsp;</p>'}</${cell.tag}>`).join('')}</tr>`;
		const part = (name, list) => (list.length ? `<${name}>${list.map(rowHtml).join('')}</${name}>` : '');

		return `<table>${part('thead', rows.slice(0, headings))}${part('tbody', rows.slice(headings))}</table>`;
	}

	// left, center, right, justify: the paragraphs inside are aligned.
	return blocksHtml(trimBreaks(node.children), options, ALIGN[node.tag]);
}

/** The line break right after an opening tag and right before a closing one belongs to the tags, not to the text. */
function trimBreaks(children) {
	const list = children.slice();

	if (list.length && list[0].text !== undefined) {
		list[0] = { text: list[0].text.replace(/^\n/, '') };
	}

	const last = list.length - 1;

	if (last >= 0 && list[last].text !== undefined) {
		list[last] = { text: list[last].text.replace(/\n$/, '') };
	}

	return list;
}

/**
 * The HTML of the editor for a message.
 *
 * @param {string} bbcode The message.
 * @param {{smileyPath?: string}} options The address of the folder of the emoticons of this site.
 */
export function bbcodeToHtml(bbcode, options = {}) {
	const tree = parse(tokenize(String(bbcode ?? '').replace(/\r\n?/g, '\n')));

	return blocksHtml(tree.children, options);
}

/* ------------------------------------------------------------------------------------------------------------------------------
 * HTML -> BBCode
 * ---------------------------------------------------------------------------------------------------------------------------- */

const VOID = new Set(['br', 'img', 'hr', 'input', 'meta', 'link', 'wbr', 'col', 'source']);
const BLOCK = new Set(['p', 'div', 'blockquote', 'pre', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'figure', 'table']);

function parseAttributes(source) {
	const attrs = {};
	const pattern = /([^\s=/>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g;
	let match;

	while ((match = pattern.exec(source)) !== null) {
		attrs[match[1].toLowerCase()] = decodeEntities(match[2] ?? match[3] ?? match[4] ?? '');
	}

	return attrs;
}

/** A tree of the HTML of the editor (which writes well-formed HTML). */
export function parseHtml(html) {
	const root = { name: '#root', attrs: {}, children: [] };
	const stack = [root];
	const pattern = /<!--[\s\S]*?-->|<\/([a-zA-Z][\w-]*)\s*>|<([a-zA-Z][\w-]*)((?:\s+[^\s=/>]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*)\s*(\/?)>|([^<]+|<)/g;
	let match;

	while ((match = pattern.exec(html)) !== null) {
		const top = stack[stack.length - 1];

		if (match[0].startsWith('<!--')) {
			continue;
		}

		if (match[1]) {
			const name = match[1].toLowerCase();
			const at = stack.map((node) => node.name).lastIndexOf(name);

			if (at > 0) {
				stack.length = at;
			}

			continue;
		}

		if (match[2]) {
			const node = { name: match[2].toLowerCase(), attrs: parseAttributes(match[3] ?? ''), children: [] };
			top.children.push(node);

			if (!VOID.has(node.name) && !match[4]) {
				stack.push(node);
			}

			continue;
		}

		top.children.push({ text: decodeEntities(match[5]) });
	}

	return root;
}

function styleOf(node, property) {
	const match = new RegExp(`(?:^|;)\\s*${property}\\s*:\\s*([^;]+)`, 'i').exec(node.attrs.style ?? '');

	return match ? match[1].trim() : '';
}

function plainText(node) {
	if (node.text !== undefined) {
		return node.text;
	}

	return node.name === 'br' ? '\n' : node.children.map(plainText).join('');
}

/** The BBCode of the inline content of a node. */
function inlineBbcode(nodes) {
	let out = '';

	for (const node of nodes) {
		if (node.text !== undefined) {
			out += node.text.replace(/ /g, ' ');
			continue;
		}

		const inner = () => inlineBbcode(node.children);

		switch (node.name) {
			case 'br':
				out += '\n';
				break;
			case 'strong':
			case 'b':
				out += `[b]${inner()}[/b]`;
				break;
			case 'i':
			case 'em':
				out += `[i]${inner()}[/i]`;
				break;
			case 'u':
				out += `[u]${inner()}[/u]`;
				break;
			case 's':
			case 'del':
			case 'strike':
				out += `[s]${inner()}[/s]`;
				break;
			case 'sub':
				out += `[sub]${inner()}[/sub]`;
				break;
			case 'sup':
				out += `[sup]${inner()}[/sup]`;
				break;
			case 'code':
				out += inner();
				break;
			case 'a':
				out += linkBbcode(node);
				break;
			case 'img':
				out += imageBbcode(node);
				break;
			case 'span':
				out += spanBbcode(node);
				break;
			default:
				out += inner();
		}
	}

	return out;
}

function spanBbcode(node) {
	let out = inlineBbcode(node.children);
	const size = node.attrs['data-kunena-size'] ?? sizeOf(styleOf(node, 'font-size'));
	const color = styleOf(node, 'color')?.replaceAll('/**/', ' ');

	if (size) {
		out = `[size=${size}]${out}[/size]`;
	}

	// Pasted text has colours which only its page knows, var(--text): the forum refuses them, and the post showed the tag as text.
	if (/^(?:#?[a-z0-9._ -]+|(?:rgba?|hsla?|hwb|(?:ok)?(?:lab|lch)|color)\([a-z0-9.%,+/ -]+\))$/i.test(color)) {
		out = `[color=${color}]${out}[/color]`;
	}

	return out;
}

/** The [size] of a font size of the editor (the sizes of Kunena), or the size as it is. */
function sizeOf(fontSize) {
	if (!fontSize) {
		return '';
	}

	const found = Object.entries(SIZES).find(([, value]) => value === fontSize);

	return found ? found[0] : fontSize;
}

function linkBbcode(node) {
	const href = node.attrs.href ?? '';
	const text = inlineBbcode(node.children);

	// A telephone number is no link in the forum: the post showed the tag as text. Nor is a place in the pasted page (#chapter, or an anchor without an address).
	if (href === '' || /^(?:tel:|sms:|javascript:|#)/i.test(href)) {
		return text;
	}

	// [email] takes an address only: with a subject behind it (mailto:a@example.org?subject=Hello) the post showed the tag as text.
	if (/^mailto:[^?]*$/i.test(href)) {
		// An address with a % which is no escape (a%b@example.org) is kept as it is written: decodeURIComponent() threw, the editor
		// stopped converting, and the edits of the message were lost on submit.
		let address;

		try {
			address = decodeURIComponent(href.slice(7));
		} catch {
			address = href.slice(7);
		}

		// A link made without a text has its address as the text (CKEditor writes the href, mailto: included).
		return text === address || text === href || text === '' ? `[email]${address}[/email]` : `[email=${address}]${text}[/email]`;
	}

	const blank = node.attrs.target === '_blank';
	const target = blank ? ` target=${node.attrs['data-kunena-target'] || '_blank'}` : '';
	// A bracket in the address ends the tag ([url=https://example.org/?f[]=1]): the post showed the tag as text.
	const address = href.replace(/\[/g, '%5B').replace(/]/g, '%5D');

	if (text === href && !target) {
		return `[url]${address}[/url]`;
	}

	return `[url=${address}${target}]${text}[/url]`;
}

function imageBbcode(node) {
	let params = node.attrs['data-kunena-params'] ?? '';
	// The size which was dragged in the editor is in the style, the attribute has the one of the message.
	const dragged = (styleOf(node, 'width').match(/^(\d+(?:\.\d+)?)px$/) ?? [])[1];
	const width = dragged ? String(Math.round(Number(dragged))) : node.attrs.width;

	// The size which the editor shows: written back into the parameters, when it changed.
	if (width) {
		const size = /(^|\s)size=(\d+)(x\d+)?/.exec(params);

		if (!size) {
			params = `size=${width}` + (params ? ` ${params}` : '');
		} else if (size[2] !== String(width)) {
			params = params.replace(size[0], `${size[1]}size=${width}`);
		}
	}

	return `[img${params ? ' ' + params : ''}]${node.attrs.src ?? ''}[/img]`;
}

/** The BBCode of the blocks inside a block (a quote, a list item): as the top level. */
function blocksBbcode(nodes) {
	return groupAlign(nodes);
}

function blockBbcode(node) {
	switch (node.name) {
		case 'p':
		case 'div':
		case 'h1':
		case 'h2':
		case 'h3':
		case 'h4':
		case 'h5':
		case 'h6': {
			const text = inlineBbcode(node.children);
			const align = styleOf(node, 'text-align');

			return { text: text === ' ' ? '' : text, align: align && align !== 'left' ? align : (align === 'left' ? 'left' : '') };
		}
		case 'pre': {
			const code = node.children.find((child) => child.name === 'code') ?? node;
			const chosen = ((code.attrs.class ?? '').match(/language-([\w-]+)/) ?? [])[1] ?? 'plaintext';
			const [written, unknown] = (node.attrs['data-kunena-code'] ?? '').split(':');
			const language = chosen === 'plaintext' && unknown ? unknown : chosen;
			const form = written && written !== 'none' ? written : 'type';
			const open = language === 'plaintext' ? '[code]' : (form === 'equals' ? `[code=${language}]` : `[code type=${language}]`);

			return { text: `${open}\n${plainText(code)}\n[/code]` };
		}
		case 'blockquote': {
			const author = node.attrs['data-kunena-quote'];

			return { text: `[quote${author ?? ''}]${blocksBbcode(node.children)}[/quote]` };
		}
		case 'ul':
		case 'ol': {
			// The names of CSS for the letters (a pasted list) and those of CKEditor.
			const style = styleOf(node, 'list-style-type').replace(/-alpha$/, '-latin');
			const known = Object.keys(LIST_STYLES).find((name) => LIST_STYLES[name] === style && BULLETS.has(name) === (node.name === 'ul'));
			const type = known ?? (node.name === 'ol' ? '1' : '');
			const items = node.children.filter((child) => child.name === 'li').map((li) => `[*]${blocksBbcode(li.children)}`);

			return { text: `[list${type ? '=' + type : ''}]\n${items.join('\n')}\n[/list]` };
		}
		case 'table':
			return { text: tableBbcode(node) };
		default:
			return { text: blocksBbcode(node.children) };
	}
}

/**
 * The BBCode of a table. BBCode has no joined cells: the text is in the first one, the others are empty, so the columns stay in line.
 */
function tableBbcode(table) {
	const rows = table.children
		.flatMap((child) => (['thead', 'tbody', 'tfoot'].includes(child.name) ? child.children : [child]))
		.filter((child) => child.name === 'tr');
	const grid = rows.map(() => []);

	rows.forEach((row, y) => {
		let x = 0;

		for (const cell of row.children.filter((child) => child.name === 'td' || child.name === 'th')) {
			while (grid[y][x] !== undefined) {
				x++;
			}

			const text = blocksBbcode(cell.children);
			const width = Math.max(1, parseInt(cell.attrs.colspan, 10) || 1);
			const height = Math.max(1, parseInt(cell.attrs.rowspan, 10) || 1);

			for (let dy = 0; dy < height && y + dy < rows.length; dy++) {
				for (let dx = 0; dx < width; dx++) {
					grid[y + dy][x + dx] = `[${cell.name}]${dx || dy || text.trim() === '' ? '' : text}[/${cell.name}]`;
				}
			}
		}
	});

	const lines = grid.filter((cells) => cells.length).map((cells) => `[tr]${Array.from(cells, (cell) => cell ?? '[td][/td]').join('')}[/tr]`);

	return lines.length ? `[table]\n${lines.join('\n')}\n[/table]` : '';
}

/**
 * The BBCode of the HTML of the editor.
 *
 * @param {string} html The HTML of the editor.
 */
export function htmlToBbcode(html) {
	return groupAlign(parseHtml(String(html ?? '')).children);
}

/**
 * The blocks of the top level: the paragraphs with the same alignment one after the other are one [center]...[/center].
 */
function groupAlign(nodes) {
	const out = [];
	let group = null;
	let inline = [];

	const flushInline = () => {
		if (inline.length) {
			out.push(inlineBbcode(inline));
		}

		inline = [];
	};

	const flushGroup = () => {
		if (group) {
			out.push(`[${group.align}]${group.lines.join('\n')}[/${group.align}]`);
		}

		group = null;
	};

	for (const node of nodes) {
		if (node.text !== undefined && node.text.trim() === '' && !inline.length) {
			continue;
		}

		if (node.text !== undefined || !BLOCK.has(node.name)) {
			flushGroup();
			inline.push(node);
			continue;
		}

		flushInline();
		const block = blockBbcode(node);

		if (block.align && ALIGN[block.align]) {
			if (group && group.align === block.align) {
				group.lines.push(block.text);
			} else {
				flushGroup();
				group = { align: block.align, lines: [block.text] };
			}

			continue;
		}

		flushGroup();
		out.push(block.text);
	}

	flushInline();
	flushGroup();

	return out.join('\n');
}
