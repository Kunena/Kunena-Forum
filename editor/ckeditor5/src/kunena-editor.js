/**
 * Kunena Component
 *
 * The editor of Kunena: CKEditor 5 with the BBCode of Kunena (bbcode.js), the buttons of the tags of Kunena, and a small API for
 * the scripts of the templates (window.KunenaEditor), which do not depend on CKEditor:
 *
 *   KunenaEditor.create(textarea, options)   the editor of a textarea (a promise)
 *   KunenaEditor.get(id)                     the editor of the textarea with this id, or null
 *   KunenaEditor.ready(id, callback)         call back when the editor of this textarea is ready (at once when it is)
 *
 * An editor of this API: getData() and setData(bbcode), insertText(text), focus(), setCommandEnabled(name, enabled),
 * on('change', callback), and editor (the CKEditor 5 editor itself).
 *
 * Built with editor/ckeditor5/build.mjs into media/kunena/core/js/ckeditor5/.
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 */

import {
	Alignment,
	Autoformat,
	BlockQuote,
	Bold,
	ButtonView,
	ClassicEditor,
	Clipboard,
	CodeBlock,
	Essentials,
	FontColor,
	FontSize,
	GeneralHtmlSupport,
	HtmlDataProcessor,
	Image,
	ImageInline,
	ImageInsertViaUrl,
	ImageResize,
	Italic,
	LinkEditing,
	LinkUI,
	List,
	ListProperties,
	Mention,
	Paragraph,
	PasteFromOffice,
	Plugin,
	SourceEditing,
	Strikethrough,
	Subscript,
	Superscript,
	Table,
	TableToolbar,
	Underline,
	Undo,
	UpcastWriter,
} from 'ckeditor5';

import { bbcodeToHtml, CODE_LANGUAGES, htmlToBbcode, SIZES } from './bbcode.js';
import { DIALOG_BUTTONS, KunenaDialogs } from './dialogs.js';
import { ICONS } from './icons.js';
import { editSource, insertIntoSource, sourceArea } from './source.js';

const text = (key, fallback) => (window.Joomla && window.Joomla.Text ? window.Joomla.Text._(key, fallback) : fallback);
const option = (key, fallback) => (window.Joomla && window.Joomla.getOptions ? window.Joomla.getOptions(key, fallback) : fallback);

/**
 * The data of the editor is BBCode: the HTML of the editor is made from the BBCode when it is loaded, and the BBCode from the HTML
 * when it is read.
 */
class BBCodeDataProcessor {
	constructor(document, options) {
		this._html = new HtmlDataProcessor(document);
		this._options = options;
	}

	toView(data) {
		return this._html.toView(bbcodeToHtml(data, this._options));
	}

	toData(fragment) {
		return htmlToBbcode(this._html.toData(fragment));
	}

	registerRawContentMatcher(pattern) {
		this._html.registerRawContentMatcher(pattern);
	}

	useFillerType(type) {
		this._html.useFillerType(type);
	}
}

class KunenaBBCode extends Plugin {
	static get pluginName() {
		return 'KunenaBBCode';
	}

	init() {
		const editor = this.editor;
		editor.data.processor = new BBCodeDataProcessor(editor.data.viewDocument, { smileyPath: option('com_kunena.ckeditor_smiley_path', '') });
	}
}

/**
 * The buttons which wrap the selected text in a tag of Kunena ([spoiler]...[/spoiler]); the tag is text in the editor, as in the
 * message. The content of the tags of a service (plain) is an address or a number, without formatting.
 */
const WRAP_BUTTONS = [
	{ name: 'spoiler', tag: 'spoiler', label: 'COM_KUNENA_EDITOR_SPOILER', fallback: 'Spoiler' },
	{ name: 'hidetext', tag: 'hide', label: 'COM_KUNENA_EDITOR_HIDE', fallback: 'Hidden text' },
	{ name: 'confidential', tag: 'confidential', label: 'COM_KUNENA_EDITOR_CONFIDENTIAL', fallback: 'Confidential' },
	{ name: 'ebay', tag: 'ebay', label: 'COM_KUNENA_EDITOR_EBAY', fallback: 'eBay', plain: true },
	{ name: 'instagram', tag: 'instagram', label: 'COM_KUNENA_EDITOR_INSTAGRAM', fallback: 'Instagram', plain: true },
	{ name: 'x', tag: 'tweet', label: 'COM_KUNENA_EDITOR_TWEET', fallback: 'X', plain: true },
	{ name: 'soundcloud', tag: 'soundcloud', label: 'COM_KUNENA_EDITOR_SOUNDCLOUD', fallback: 'SoundCloud', plain: true },
];

class KunenaTags extends Plugin {
	static get pluginName() {
		return 'KunenaTags';
	}

	init() {
		const editor = this.editor;

		for (const button of WRAP_BUTTONS) {
			editor.ui.componentFactory.add(button.name, (locale) => {
				const view = new ButtonView(locale);

				view.set({ label: text(button.label, button.fallback), icon: ICONS[button.name], tooltip: true });
				markButton(view, button.name);
				view.on('execute', () => {
					const between = wrapSelection(editor, `[${button.tag}]`, `[/${button.tag}]`, button.plain);

					if (!sourceArea(editor)) {
						editor.editing.view.focus();
					}

					// Behind the tags, the text which was typed next was not hidden: everybody read it. After the focus, which brings the
					// cursor of the browser back.
					if (between) {
						editor.model.change((writer) => writer.setSelection(between));
					}
				});

				return view;
			});
		}
	}
}

/** The name of a button of Kunena on its view and on its element (data-kunena-button), for setCommandEnabled() and the templates. */
export function markButton(view, name) {
	view.kunenaName = name;
	view.extendTemplate({ attributes: { 'data-kunena-button': name } });
}

/**
 * Mentions: while @name is typed, the users of the feed of Kunena; the chosen user is written as [mention userid=12]name[/mention],
 * text as the other tags of Kunena (the server shows the mention).
 */
class KunenaMention extends Plugin {
	static get pluginName() {
		return 'KunenaMention';
	}

	init() {
		const command = this.editor.commands.get('mention');

		if (!command) {
			return;
		}

		command.on('execute', (event, args) => {
			const { mention, range } = args[0] ?? {};

			if (!mention || mention.userid === undefined) {
				return;
			}

			event.stop();
			this.editor.model.change((writer) => {
				this.editor.model.insertContent(writer.createText(`[mention userid=${mention.userid}]${mention.username}[/mention] `), range);
			});
		}, { priority: 'high' });
	}
}

function mentionConfig(feed) {
	return {
		feeds: [{
			marker: '@',
			minimumCharacters: 1,
			feed: async (query) => (await feed(query)).map((user) => ({
				id: '@' + user.username,
				userid: user.userid ?? user.id,
				username: user.username,
				avatar: user.avatar,
			})),
			itemRenderer: (item) => {
				const element = document.createElement('span');
				const avatar = document.createElement('img');
				const name = document.createElement('strong');

				avatar.src = item.avatar || '';
				avatar.width = 24;
				avatar.height = 24;
				avatar.alt = '';
				name.textContent = ' ' + item.username;
				element.className = 'kunena-mention-item';
				element.append(avatar, name);

				return element;
			},
		}],
	};
}

/**
 * Put an opening and a closing tag (text) around the selected content, which stays as it is: the lines, the formatting, the links, the
 * images and the lists. It was replaced by its bare text in one line.
 */
function wrapContent(model, writer, open, close) {
	const { selection } = model.document;
	const start = selection.getFirstPosition();
	let end = selection.getLastPosition();
	const takesText = (position) => model.schema.checkChild(position, '$text') && !position.parent.is('element', 'codeBlock');

	// A selection of whole lines ends at the start of the next one.
	if (start.parent !== end.parent && end.isAtStart && end.parent.previousSibling && model.schema.checkChild(end.parent.previousSibling, '$text')) {
		end = writer.createPositionAt(end.parent.previousSibling, 'end');
	}

	// Inside the lines, when both tags are in the same line, or in plain lines of the same block: the tag of a list, of a quote or of an
	// alignment which begins or ends between them would cross ours.
	const isPlain = ({ parent }) => parent.is('element', 'paragraph') && !parent.hasAttribute('listItemId') && !parent.hasAttribute('alignment');
	const sameBlock = start.parent === end.parent || (start.parent.parent === end.parent.parent && isPlain(start) && isPlain(end));

	if (takesText(start) && takesText(end) && sameBlock) {
		writer.insertText(close, end);
		writer.insertText(open, start);

		return;
	}

	// Else on lines of their own, around the whole blocks.
	let container = start.getCommonAncestor(end);

	while (container.parent && !model.schema.checkChild(container, 'paragraph')) {
		container = container.parent;
	}

	const depth = container.getPath().length;
	const first = start.path[depth];
	const last = end.path[depth] + (end.path.length > depth + 1 ? 1 : 0);

	for (const [tag, offset] of [[close, last], [open, first]]) {
		const line = writer.createElement('paragraph');

		writer.insertText(tag, line);
		writer.insert(line, container, offset);
	}
}

/**
 * Put the selection between an opening and a closing tag, as text.
 *
 * @param {object} editor The editor.
 * @param {string} open The opening tag.
 * @param {string} close The closing tag.
 * @param {boolean} plain Only the text of the selection, without its formatting (the address in a tag of a service).
 *
 * @returns {object|undefined} The place between the tags, when nothing was selected: the cursor goes there.
 */
export function wrapSelection(editor, open, close, plain = false) {
	const inSource = editSource(editor, (value, start, end) => ({
		value: value.slice(0, start) + open + value.slice(start, end) + close + value.slice(end), start: start + open.length, end: end + open.length,
	}));

	if (inSource) {
		return undefined;
	}

	return editor.model.change((writer) => {
		const selection = editor.model.document.selection;

		if (!plain && !selection.isCollapsed) {
			wrapContent(editor.model, writer, open, close);

			return undefined;
		}

		const selected = [...selection.getRanges()]
			.map((range) => [...range.getItems()].map((item) => (item.is('$textProxy') ? item.data : '')).join(''))
			.join('');

		editor.model.insertContent(writer.createText(open + selected + close), selection);

		return selected ? undefined : selection.getFirstPosition().getShiftedBy(-close.length);
	});
}

/** Pasted images are not allowed (the attachments are for that): they are taken out of the pasted content. */
class KunenaBlockImagePaste extends Plugin {
	static get pluginName() {
		return 'KunenaBlockImagePaste';
	}

	init() {
		const clipboard = this.editor.plugins.get('ClipboardPipeline');

		clipboard.on('inputTransformation', (event, data) => {
			// An image of this text which is moved (dragged, or cut and pasted) is no new one: it was deleted.
			if (data.sourceEditorId && data.sourceEditorId === this.editor.id) {
				return;
			}

			const html = data.dataTransfer.getData('text/html');

			if (html && /<img[\s>]/i.test(html)) {
				const fragment = data.content;
				const range = this.editor.editing.view.createRangeIn(fragment);
				const images = [...range.getItems()].filter((item) => item.is('element', 'img'));

				if (images.length) {
					this.editor.editing.view.change((writer) => images.forEach((image) => writer.remove(image)));
					window.alert(text('COM_KUNENA_EDITOR_PASTE_IMAGES_NOT_ALLOWED', 'Pasting images directly into the editor is not allowed.'));
				}
			}
		});
	}
}

/**
 * Files which are dropped on the text or pasted (a screenshot) are attachments of the message: they go to the uploads of the page.
 * CKEditor took them and did nothing with them. Not with a text next to them (a picture copied from a web page, a part of a document).
 */
class KunenaFiles extends Plugin {
	static get pluginName() {
		return 'KunenaFiles';
	}

	init() {
		this.editor.editing.view.document.on('clipboardInput', (event, data) => {
			const files = [...(data.dataTransfer.files ?? [])];

			if (files.length && !data.dataTransfer.getData('text/html') && !data.dataTransfer.getData('text/plain') && window.KunenaUploader?.add?.(files)) {
				event.stop();
			}
		});
	}
}

/** BBCode has no headings: a pasted heading (from Word, a web page) is a paragraph in bold, so the structure of the text stays visible. */
class KunenaPasteHeadings extends Plugin {
	static get pluginName() {
		return 'KunenaPasteHeadings';
	}

	init() {
		this.editor.plugins.get('ClipboardPipeline').on('inputTransformation', (event, data) => {
			const writer = new UpcastWriter(this.editor.editing.view.document);
			const headings = [...writer.createRangeIn(data.content).getItems()].filter((item) => item.is('element') && /^h[1-6]$/.test(item.name));

			headings.forEach((heading) => {
				const children = [...heading.getChildren()];
				const paragraph = writer.rename('p', heading);

				if (paragraph && children.length) {
					const bold = writer.createElement('strong');

					writer.appendChild(children, bold);
					writer.appendChild(bold, paragraph);
				}
			});
		});
	}
}

const FONT_SIZES = Object.entries(SIZES).map(([size, css]) => ({
	// The largest one has no name of its own: the name of the one before it, with a "+".
	title: size === '7' ? `${text('COM_KUNENA_EDITOR_FONT_SIZE6', SIZES[6])} +` : text(`COM_KUNENA_EDITOR_SIZE_${size}`, css),
	model: size,
	view: { name: 'span', styles: { 'font-size': css }, attributes: { 'data-kunena-size': size } },
}));

const CODE_BLOCK_LANGUAGES = [
	{ language: 'plaintext', label: 'Plain text' },
	...CODE_LANGUAGES.map((language) => ({ language, label: language })),
];

/**
 * The buttons which the configuration of the template takes out (editorButtons), with the names of CKEditor 4 (Bold, JustifyRight,
 * X_Social...) or of SCEditor (bold, right, x_social...), as the backend saves them, and the buttons of this editor for them.
 */
const REMOVED_BUTTONS = {
	bold: ['bold'], italic: ['italic'], underline: ['underline'], strike: ['strikethrough'],
	superscript: ['superscript'], subscript: ['subscript'], undo: ['undo'], redo: ['redo'], source: ['sourceEditing'],
	fontsize: ['fontSize'], size: ['fontSize'], textcolor: ['fontColor'], color: ['fontColor'],
	image: ['insertImageViaUrl'], link: ['link'], unlink: ['link'], bulletedlist: ['bulletedList'], bulletlist: ['bulletedList'],
	numberedlist: ['numberedList'], orderedlist: ['numberedList'], blockquote: ['blockQuote'], quote: ['blockQuote'], code: ['codeBlock'],
	confidential: ['confidential'], hidetext: ['hidetext'], spoiler: ['spoiler'], ebay: ['ebay'], x_social: ['x'], instagram: ['instagram'],
	soundcloud: ['soundcloud'], map: ['map'], video: ['video'], smiley: ['emoticons'], emoticon: ['emoticons'], polls: ['polls'],
};
const ALIGN_BUTTONS = { justifyleft: 'left', left: 'left', justifycenter: 'center', center: 'center', justifyright: 'right', right: 'right', justifyblock: 'justify', justify: 'justify' };

/** The width of a phone, as in the style sheets of the templates (mobile.scss). */
const PHONE = '(max-width: 767.98px)';

/**
 * The buttons of the toolbar, and the alignments, from the configuration of the template (the buttons which are taken out). With oneRow
 * there is no line break: CKEditor ignores it, with a warning, in a toolbar which groups its buttons.
 */
export function toolbar(removed, available = [], oneRow = false) {
	const names = String(removed || '').split(',').map((name) => name.trim().toLowerCase()).filter(Boolean);
	const off = new Set(names.flatMap((name) => REMOVED_BUTTONS[name] ?? []));
	const alignments = ['left', 'center', 'right', 'justify'].filter((align) => !names.some((name) => ALIGN_BUTTONS[name] === align));

	if (!alignments.length) {
		off.add('alignment');
	}

	const all = [
		'undo', 'redo', '|', 'bold', 'italic', 'underline', 'strikethrough', 'subscript', 'superscript', '|', 'fontColor', 'fontSize', '|',
		'alignment', 'bulletedList', 'numberedList', 'blockQuote', 'codeBlock', '|', 'link', 'insertImageViaUrl',
		// The buttons of Kunena on the second row ('-' is a line break of the toolbar); in one row they come after a separator.
		'-', ...WRAP_BUTTONS.map((button) => button.name), ...available, '|', 'sourceEditing',
	];
	const gap = (name) => name === '|' || name === '-';
	const items = [];

	// No separator at the start, at the end or twice; the line break wins over a separator next to it.
	for (const name of all) {
		if (!gap(name)) {
			if (!off.has(name)) {
				items.push(name);
			}
		} else if (items.length && gap(items.at(-1))) {
			items[items.length - 1] = name === '-' ? '-' : items.at(-1);
		} else if (items.length) {
			items.push(name);
		}
	}

	while (items.length && gap(items.at(-1))) {
		items.pop();
	}

	return { items: oneRow ? items.map((name) => (name === '-' ? '|' : name)) : items, alignments };
}

function config(textarea, options) {
	const noLinks = option('com_kunena.ckeditor_remove_buttons_url_image', false);
	const phone = window.matchMedia(PHONE).matches;
	const buttons = toolbar([option('com_kunena.ckeditor_buttons_configuration', ''), noLinks ? 'link,image' : ''].join(','), options.buttons ?? DIALOG_BUTTONS, phone);

	const mentions = typeof options.mentions === 'function';

	return {
		licenseKey: 'GPL',
		plugins: [
			Essentials, Paragraph, Autoformat, Undo, Clipboard, Bold, Italic, Underline, Strikethrough, Subscript, Superscript, FontColor, FontSize,
			// Not Link with its AutoLink: that made a link ([url]) of an address on Enter or a space, and only a bare address becomes the player or
			// the card of its page. The forum links a bare address itself.
			Alignment, List, ListProperties, BlockQuote, CodeBlock, LinkEditing, LinkUI, Image, ImageInline, ImageInsertViaUrl, ImageResize, SourceEditing,
			// The lists of Word are lists, and a pasted table is a table ([table]): they were loose lines.
			PasteFromOffice, Table, TableToolbar,
			GeneralHtmlSupport, KunenaBBCode, KunenaTags, KunenaDialogs, KunenaBlockImagePaste, KunenaFiles, KunenaPasteHeadings,
			...(mentions ? [Mention, KunenaMention] : []),
		],
		...(mentions ? { mention: mentionConfig(options.mentions) } : {}),
		// All the buttons are shown: those which do not fit go on a next row of the toolbar. On a phone the toolbar is one row, and they
		// go into its "more" menu: the rows left no room for the text above the keyboard of the screen.
		toolbar: { items: buttons.items, shouldNotGroupWhenFull: !phone },
		language: options.language || option('com_kunena.ckeditor_language', 'en'),
		fontSize: { options: FONT_SIZES, supportAllValues: false },
		alignment: { options: buttons.alignments.length ? buttons.alignments : ['left'] },
		codeBlock: { languages: CODE_BLOCK_LANGUAGES },
		list: { properties: { styles: true, startIndex: false, reversed: false } },
		// In pixels, as the size of [img size=200]: a size in percent has no BBCode and was lost.
		image: { insert: { type: 'inline' }, resizeUnit: 'px' },
		// No button to join cells: BBCode has no joined cells.
		table: { contentToolbar: ['tableColumn', 'tableRow'] },
		link: {
			addTargetToExternalLinks: false,
			decorators: {
				newWindow: { mode: 'manual', label: text('COM_KUNENA_EDITOR_LINK_TARGET_NEW', 'Open in a new window'), attributes: { target: '_blank' } },
			},
		},
		// The parameters of Kunena which the editor has no field for (bbcode.js).
		htmlSupport: {
			allow: [
				{ name: 'a', attributes: ['data-kunena-target'] },
				{ name: 'img', attributes: ['data-kunena-params'] },
				{ name: 'pre', attributes: ['data-kunena-code'] },
				{ name: 'blockquote', attributes: ['data-kunena-quote'] },
			],
		},
		...options.config,
	};
}

/* The API of the templates ------------------------------------------------------------------------------------------------------ */

const editors = new Map();
const waiting = new Map();

class KunenaEditorInstance {
	constructor(editor, textarea) {
		this.editor = editor;
		this.textarea = textarea;
	}

	getData() {
		// In the source view the editor has the text of the view first (it takes it over when the view is left).
		if (this.isSourceMode()) {
			this.editor.plugins.get('SourceEditing').updateEditorData();
		}

		return this.editor.getData();
	}

	/**
	 * The value which the form sends: the BBCode of the editor once the text was changed in it, else the message as it was written.
	 * Called on the submit of the form (and by the tests).
	 */
	updateElement() {
		// A change in the source view is known to the editor, and marked, once it took the text over.
		if (this.isSourceMode()) {
			this.getData();
		}

		if (this.textarea.dataset.kunenaChanged === '1') {
			this.textarea.value = this.getData();
		}

		return this.textarea.value;
	}

	/** Whether the editor shows the source (the BBCode as text). */
	isSourceMode() {
		return this.editor.plugins.has('SourceEditing') && this.editor.plugins.get('SourceEditing').isSourceEditingMode;
	}

	/** Show the source, or the formatted text again. */
	setSourceMode(on) {
		if (this.editor.plugins.has('SourceEditing')) {
			this.editor.plugins.get('SourceEditing').isSourceEditingMode = Boolean(on);
		}
	}

	setData(bbcode) {
		this.editor.setData(String(bbcode ?? ''));
		editSource(this.editor, () => ({ value: String(bbcode ?? ''), start: 0, end: 0 }));
		this.textarea.value = String(bbcode ?? '');
		this.textarea.dataset.kunenaChanged = '';
	}

	insertText(value) {
		if (insertIntoSource(this.editor, String(value))) {
			return;
		}

		this.editor.model.change((writer) => {
			this.editor.model.insertContent(writer.createText(String(value)));
		});
	}

	focus() {
		this.editor.editing.view.focus();
	}

	/**
	 * Take every match of a pattern out of the texts of the editor (the [attachment=12]...[/attachment] of a removed file) and leave
	 * everything else as it is: the paragraphs, the formatting and the undo history.
	 *
	 * @return {number} The number of matches which were taken out.
	 */
	removeText(pattern) {
		const model = this.editor.model;
		const global = new RegExp(pattern.source, pattern.flags.includes('g') ? pattern.flags : pattern.flags + 'g');
		const source = sourceArea(this.editor);

		if (source) {
			const count = [...source.value.matchAll(global)].length;

			if (count) {
				editSource(this.editor, (value, start) => {
					const before = value.slice(0, start).replace(global, '').length;

					return { value: value.replace(global, ''), start: before, end: before };
				});
			}

			return count;
		}

		const ranges = [];

		for (const { item } of model.createRangeIn(model.document.getRoot()).getWalker({ ignoreElementEnd: true })) {
			if (!item.is('$textProxy')) {
				continue;
			}

			for (const match of item.data.matchAll(global)) {
				const start = item.startOffset + match.index;
				ranges.push(model.createRange(
					model.createPositionAt(item.parent, start),
					model.createPositionAt(item.parent, start + match[0].length),
				));
			}
		}

		if (ranges.length) {
			model.change((writer) => ranges.reverse().forEach((range) => writer.remove(range)));
		}

		return ranges.length;
	}

	/** Enable or disable a button (the poll button when the category has no polls). */
	setCommandEnabled(name, enabled) {
		const item = [...this.editor.ui.view.toolbar.items].find((view) => view.kunenaName === name);
		const command = this.editor.commands.get(name);

		if (command) {
			enabled ? command.clearForceDisabled('kunena') : command.forceDisabled('kunena');
		}

		if (item) {
			item.isEnabled = enabled;
		}
	}

	on(event, callback) {
		if (event === 'change') {
			this.editor.model.document.on('change:data', () => callback(this));
		}
	}
}

const KunenaEditor = {
	async create(textarea, options = {}) {
		const element = typeof textarea === 'string' ? document.getElementById(textarea) : textarea;
		const editor = await ClassicEditor.create(element, config(element, options));
		const instance = new KunenaEditorInstance(editor, element);

		// The textarea keeps the BBCode: the form, the drafts and the leave warning read it. It keeps the message as it was written
		// until the text is changed in the editor: a message which is sent without a change of its text is not rewritten by the editor
		// (which writes some things in its own way, the order of [b][i] around the same text for example).
		editor.model.document.on('change:data', () => {
			element.value = editor.getData();
		});
		// What is typed in the source view is a change too: the editor takes it over only when the view is left. The submit button of a new
		// post stayed off, and the text was not kept for a page which is closed.
		let typed = 0;
		element.form?.addEventListener('input', (event) => {
			if (event.target === sourceArea(editor)) {
				clearTimeout(typed);
				typed = setTimeout(() => instance.getData(), 300);
			}
		});
		element.form?.addEventListener('submit', () => instance.updateElement(), true);
		// CKEditor writes its text into the textarea on the submit too, after ours: a message without a change was rewritten after all.
		editor.updateSourceElement = () => instance.updateElement();
		// The Cancel of a form is a reset: the textarea gets the message as the page gave it, the editor shows it again. The editor kept
		// the text which was typed, and the next submit sent it (it was marked as changed).
		element.form?.addEventListener('reset', () => {
			// The reset event comes before the fields are reset.
			setTimeout(() => instance.setData(element.value), 0);
		});
		editor.model.document.on('change:data', () => {
			element.dataset.kunenaChanged = '1';
		});

		editors.set(element.id, instance);
		(waiting.get(element.id) ?? []).forEach((callback) => callback(instance));
		waiting.delete(element.id);

		return instance;
	},

	get(id) {
		return editors.get(id) ?? null;
	},

	ready(id, callback) {
		if (editors.has(id)) {
			callback(editors.get(id));
		} else {
			waiting.set(id, [...(waiting.get(id) ?? []), callback]);
		}
	},

	wrapSelection,
};

window.KunenaEditor = KunenaEditor;

export default KunenaEditor;
