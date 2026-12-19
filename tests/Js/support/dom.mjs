/**
 * A small DOM for the tests of the scripts of the forum in Node: only what those scripts use (no package of npm is needed). It reads
 * HTML, knows the usual selectors, sends events down and up the tree, and has the fields of a form. It draws nothing: an element has no
 * size, and it is visible when neither it nor an element around it has display: none or hidden.
 */

const VOID = new Set(['area', 'br', 'col', 'hr', 'img', 'input', 'link', 'meta', 'source', 'wbr']);
const RAW = new Set(['script', 'style', 'textarea', 'title']);
const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: '\u00a0' };

const decode = (text) => text.replace(/&(#\d+|\w+);/g, (all, name) => (name[0] === '#' ? String.fromCodePoint(Number(name.slice(1))) : ENTITIES[name] ?? all));
const encode = (text) => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const dashed = (name) => name.replace(/[A-Z]/g, (letter) => '-' + letter.toLowerCase());

/* ---- Events ---- */

export class Event {
	constructor(type, options = {}) {
		Object.assign(this, { bubbles: false, cancelable: false, relatedTarget: null, button: 0, ctrlKey: false, metaKey: false, shiftKey: false, altKey: false }, options);
		this.type = type;
		this.target = null;
		this.currentTarget = null;
		this.defaultPrevented = false;
		this.stopped = false;
		this.results = [];
	}

	preventDefault() {
		this.defaultPrevented ||= this.cancelable;
	}

	stopPropagation() {
		this.stopped = true;
	}
}

export class CustomEvent extends Event {
	constructor(type, options = {}) {
		super(type, options);
		this.detail = options.detail ?? null;
	}
}

export class EventTarget {
	constructor() {
		this.listeners = [];
	}

	addEventListener(type, listener, options) {
		this.listeners.push({ type, listener, capture: options === true || Boolean(options?.capture), once: Boolean(options?.once) });
	}

	/** The targets above this one, the nearest first. */
	path() {
		return [];
	}

	hear(event, phase) {
		event.currentTarget = this;
		this.listeners.filter((entry) => entry.type === event.type && (phase === 'target' || entry.capture === (phase === 'capture'))).forEach((entry) => {
			if (entry.once) {
				this.listeners = this.listeners.filter((other) => other !== entry);
			}

			event.results.push(entry.listener.call(this, event));
		});
	}

	dispatchEvent(event) {
		const above = this.path();

		event.target = this;
		[...above].reverse().forEach((target) => !event.stopped && target.hear(event, 'capture'));

		if (!event.stopped) {
			this.hear(event, 'target');
		}

		if (event.bubbles) {
			above.forEach((target) => !event.stopped && target.hear(event, 'bubble'));
		}

		return !event.defaultPrevented;
	}
}

/* ---- Selectors ---- */

const selectors = new Map();
const COMPARISONS = {
	'=': (own, value) => own === value,
	'^=': (own, value) => own.startsWith(value),
	'$=': (own, value) => own.endsWith(value),
	'*=': (own, value) => own.includes(value),
	'~=': (own, value) => own.split(/\s+/).includes(value),
};
const STATES = {
	checked: (element) => element.checked === true || element.selected === true,
	scope: (element, scope) => element === scope,
	modal: (element) => element.modal === true,
	'popover-open': (element) => element.popoverOpen === true,
};

/** "a.b[c] > d, e": a list of selectors, each one a list of steps {combinator, tests}. */
const parseSelector = (selector) => {
	if (selectors.has(selector)) {
		return selectors.get(selector);
	}

	const unknown = () => new Error(`The DOM of the tests does not know the selector "${selector}".`);
	const list = [[]];
	let rest = selector.trim();
	let combinator = ' ';

	while (rest) {
		const tests = [];
		let found;

		for (;;) {
			if (!tests.length && (found = /^(\*|[a-z][\w-]*)/i.exec(rest))) {
				const tag = found[1].toUpperCase();

				tests.push((element) => tag === '*' || element.tagName === tag);
			} else if ((found = /^([#.])((?:[\w-]|\\.)+)/.exec(rest))) {
				const name = found[2].replace(/\\(.)/g, '$1');

				tests.push(found[1] === '#' ? (element) => element.id === name : (element) => element.classList.contains(name));
			} else if ((found = /^\[([\w-]+)(?:([\^$*~]?=)(?:"((?:[^"\\]|\\.)*)"|([\w-]+)))?]/.exec(rest))) {
				const [, name, operator] = found;
				const value = (found[3] ?? found[4] ?? '').replace(/\\(.)/g, '$1');

				tests.push((element) => element.hasAttribute(name) && (!operator || COMPARISONS[operator](element.getAttribute(name), value)));
			} else if ((found = /^:not\(([^()]+)\)/.exec(rest))) {
				const inner = found[1];

				tests.push((element) => !element.matches(inner));
			} else if ((found = /^:([\w-]+)/.exec(rest)) && STATES[found[1]]) {
				tests.push(STATES[found[1]]);
			} else {
				break;
			}

			rest = rest.slice(found[0].length);
		}

		if (!tests.length) {
			throw unknown();
		}

		list.at(-1).push({ combinator, tests });
		found = /^\s*([,>+])\s*|^\s+/.exec(rest);

		if (rest && !found) {
			throw unknown();
		}

		rest = rest.slice(found?.[0].length ?? 0);
		combinator = found?.[1] ?? ' ';

		if (combinator === ',') {
			list.push([]);
			combinator = ' ';
		}
	}

	selectors.set(selector, list);

	return list;
};

const matchesSteps = (element, steps, scope) => {
	const step = steps.at(-1);

	if (!element || !step.tests.every((test) => test(element, scope))) {
		return false;
	}

	if (steps.length === 1) {
		return true;
	}

	const before = steps.slice(0, -1);

	if (step.combinator === '>') {
		return matchesSteps(element.parentElement, before, scope);
	}

	if (step.combinator === '+') {
		return matchesSteps(element.previousElementSibling, before, scope);
	}

	for (let above = element.parentElement; above; above = above.parentElement) {
		if (matchesSteps(above, before, scope)) {
			return true;
		}
	}

	return false;
};

/* ---- Nodes ---- */

class Node extends EventTarget {
	constructor() {
		super();
		this.childNodes = [];
		this.parentNode = null;
	}

	get parentElement() {
		return this.parentNode instanceof Element ? this.parentNode : null;
	}

	get firstChild() {
		return this.childNodes[0] ?? null;
	}

	get children() {
		return this.childNodes.filter((node) => node instanceof Element);
	}

	get firstElementChild() {
		return this.children[0] ?? null;
	}

	get textContent() {
		return this.childNodes.map((node) => node.textContent).join('');
	}

	set textContent(text) {
		this.replaceChildren(...(String(text) === '' ? [] : [String(text)]));
	}

	get isConnected() {
		return this.getRoot() instanceof Document;
	}

	getRoot() {
		return this.parentNode ? this.parentNode.getRoot() : this;
	}

	path() {
		const above = [];

		for (let node = this.parentNode; node; node = node.parentNode) {
			above.push(node);
		}

		const window = (above.at(-1) ?? this).defaultView;

		return window ? [...above, window] : above;
	}

	insert(index, nodes) {
		const added = nodes.flatMap((node) => (node instanceof Fragment ? [...node.childNodes] : [node instanceof Node ? node : new Text(node)]));
		const next = this.childNodes.slice(index).find((node) => !added.includes(node));

		added.forEach((node) => {
			node.parentNode?.drop(node);
			node.parentNode = this;
		});
		this.childNodes.splice(next ? this.childNodes.indexOf(next) : this.childNodes.length, 0, ...added);
	}

	drop(node) {
		this.childNodes = this.childNodes.filter((other) => other !== node);
		node.parentNode = null;
	}

	append(...nodes) {
		this.insert(this.childNodes.length, nodes);
	}

	appendChild(node) {
		this.append(node);

		return node;
	}

	insertBefore(node, next) {
		this.insert(next ? this.childNodes.indexOf(next) : this.childNodes.length, [node]);

		return node;
	}

	prepend(...nodes) {
		this.insert(0, nodes);
	}

	before(...nodes) {
		this.parentNode.insert(this.parentNode.childNodes.indexOf(this), nodes);
	}

	after(...nodes) {
		this.parentNode.insert(this.parentNode.childNodes.indexOf(this) + 1, nodes);
	}

	replaceWith(...nodes) {
		const parent = this.parentNode;
		const index = parent.childNodes.indexOf(this);

		parent.drop(this);
		parent.insert(index, nodes);
	}

	replaceChildren(...nodes) {
		[...this.childNodes].forEach((node) => this.drop(node));
		this.append(...nodes);
	}

	remove() {
		this.parentNode?.drop(this);
	}

	contains(node) {
		for (let above = node; above; above = above.parentNode) {
			if (above === this) {
				return true;
			}
		}

		return false;
	}

	querySelectorAll(selector) {
		const list = parseSelector(selector);
		const found = [];
		const walk = (node) => node.children.forEach((child) => {
			if (list.some((steps) => matchesSteps(child, steps, this))) {
				found.push(child);
			}

			walk(child);
		});

		walk(this);

		return found;
	}

	querySelector(selector) {
		return this.querySelectorAll(selector)[0] ?? null;
	}
}

class Text extends Node {
	constructor(data) {
		super();
		this.data = String(data);
		this.nodeType = 3;
	}

	get textContent() {
		return this.data;
	}

	cloneNode() {
		return new Text(this.data);
	}
}

class Fragment extends Node {}

export class Element extends Node {
	constructor(tag) {
		super();
		this.tagName = tag.toUpperCase();
		this.nodeType = 1;
		this.map = new Map();
		this.style = {};
		this.dataset = new Proxy({}, {
			get: (target, name) => (typeof name === 'string' ? this.getAttribute('data-' + dashed(name)) ?? undefined : undefined),
			set: (target, name, value) => {
				this.setAttribute('data-' + dashed(name), value);

				return true;
			},
		});
	}

	get attributes() {
		return [...this.map].map(([name, value]) => ({ name, value }));
	}

	getAttribute(name) {
		return this.map.get(name.toLowerCase()) ?? null;
	}

	setAttribute(name, value) {
		this.map.set(name.toLowerCase(), String(value));

		if (name === 'style') {
			String(value).split(';').filter((rule) => rule.includes(':')).forEach((rule) => {
				const [property, ...rest] = rule.split(':');

				this.style[property.trim().replace(/-(\w)/g, (all, letter) => letter.toUpperCase())] = rest.join(':').trim();
			});
		}
	}

	hasAttribute(name) {
		return this.map.has(name.toLowerCase());
	}

	removeAttribute(name) {
		this.map.delete(name.toLowerCase());
	}

	get classList() {
		const names = () => this.className.split(/\s+/).filter(Boolean);
		const set = (list) => { this.className = [...new Set(list)].join(' '); };

		return {
			contains: (name) => names().includes(name),
			add: (...added) => set([...names(), ...added]),
			remove: (...removed) => set(names().filter((name) => !removed.includes(name))),
			toggle: (name, on = !names().includes(name)) => set(on ? [...names(), name] : names().filter((other) => other !== name)),
		};
	}

	get innerHTML() {
		return this.childNodes.map((node) => (node instanceof Text ? encode(node.data) : node.outerHTML)).join('');
	}

	set innerHTML(html) {
		this.replaceChildren(...parse(html));
	}

	get outerHTML() {
		const tag = this.tagName.toLowerCase();
		const attributes = this.attributes.map(({ name, value }) => ` ${name}="${encode(value)}"`).join('');

		return `<${tag}${attributes}>${VOID.has(tag) ? '' : `${this.innerHTML}</${tag}>`}`;
	}

	sibling(step) {
		const all = this.parentNode?.children ?? [];

		return all[all.indexOf(this) + step] ?? null;
	}

	get nextElementSibling() {
		return this.sibling(1);
	}

	get previousElementSibling() {
		return this.sibling(-1);
	}

	matches(selector) {
		return parseSelector(selector).some((steps) => matchesSteps(this, steps, this));
	}

	closest(selector) {
		return this.matches(selector) ? this : this.parentElement?.closest(selector) ?? null;
	}

	cloneNode(deep) {
		const copy = createElement(this.tagName);

		this.map.forEach((value, name) => copy.setAttribute(name, value));

		if (deep) {
			copy.append(...this.childNodes.map((node) => node.cloneNode(true)));
		}

		return copy;
	}

	/** A visible element has one box (its size is not known). */
	getClientRects() {
		for (let element = this; element; element = element.parentElement) {
			if (element.hidden || element.style.display === 'none') {
				return [];
			}
		}

		return [{}];
	}

	scrollIntoView() {
		this.scrolled = (this.scrolled ?? 0) + 1;
	}

	focus() {
		const document = this.getRoot();
		const before = document.activeElement;

		if (before === this) {
			return;
		}

		document.focused = this;

		if (before !== document.body) {
			before.dispatchEvent(new Event('blur', { relatedTarget: this }));
			before.dispatchEvent(new Event('focusout', { bubbles: true, relatedTarget: this }));
		}

		this.dispatchEvent(new Event('focusin', { bubbles: true, relatedTarget: before }));
	}

	blur() {
		this.getRoot().focused = null;
		this.dispatchEvent(new Event('blur'));
		this.dispatchEvent(new Event('focusout', { bubbles: true }));
	}

	/**
	 * A click, as the browser does it: none on a disabled button, a checkbox changes before the listeners hear of it, a submit button
	 * sends its form. For the tests: the promise says when the listeners are done, `clicked` is the event.
	 */
	click(options = {}) {
		if (this.disabled) {
			return Promise.resolve();
		}

		if (this.tagName === 'INPUT' && this.type === 'checkbox') {
			this.checked = !this.checked;
		}

		const event = new Event('click', { bubbles: true, cancelable: true, ...options });

		this.clicked = event;
		this.dispatchEvent(event);

		if (!event.defaultPrevented && this.type === 'submit' && this.form) {
			this.form.requestSubmit();
		}

		return Promise.all(event.results);
	}
}

/** Properties which are the attribute of (almost) the same name. */
const reflect = (prototype, names, kind = 'text') => names.forEach((name) => {
	const attribute = { className: 'class', htmlFor: 'for' }[name] ?? name.toLowerCase();

	Object.defineProperty(prototype, name, kind === 'flag' ? {
		get() { return this.hasAttribute(attribute); },
		set(on) {
			if (on) {
				this.setAttribute(attribute, '');
			} else {
				this.removeAttribute(attribute);
			}
		},
	} : {
		get() { return kind === 'number' ? Number(this.getAttribute(attribute)) : this.getAttribute(attribute) ?? ''; },
		set(value) { this.setAttribute(attribute, value); },
	});
});

reflect(Element.prototype, ['id', 'className', 'title', 'rel', 'target', 'alt', 'htmlFor']);
reflect(Element.prototype, ['tabIndex'], 'number');
reflect(Element.prototype, ['hidden'], 'flag');

/* ---- The elements with a behaviour of their own ---- */

class Linked extends Element {
	address(name) {
		const value = this.getAttribute(name);

		return value === null ? '' : new URL(value, this.getRoot().baseURI ?? 'http://localhost/').href;
	}

	get href() { return this.address('href'); }

	set href(value) { this.setAttribute('href', value); }

	get src() { return this.address('src'); }

	set src(value) { this.setAttribute('src', value); }
}

class Field extends Element {
	get form() {
		return this.closest('form') ?? (this.hasAttribute('form') ? this.getRoot().getElementById(this.getAttribute('form')) : null);
	}

	get type() { return this.getAttribute('type') ?? 'text'; }

	set type(value) { this.setAttribute('type', value); }

	get value() { return this.written ?? this.getAttribute('value') ?? ''; }

	set value(value) { this.written = String(value); }

	reset() { this.written = undefined; }
}

reflect(Field.prototype, ['name', 'placeholder']);
reflect(Field.prototype, ['disabled', 'readOnly', 'required'], 'flag');

export class HTMLInputElement extends Field {
	get checked() { return this.on ?? this.hasAttribute('checked'); }

	set checked(on) {
		this.on = Boolean(on);

		// One of the radio buttons of a name.
		if (on && this.type === 'radio') {
			(this.form ?? this.getRoot()).querySelectorAll('input')
				.filter((other) => other !== this && other.type === 'radio' && other.name === this.name)
				.forEach((other) => { other.on = false; });
		}
	}

	get value() { return super.value || (this.type === 'checkbox' ? 'on' : ''); }

	set value(value) { super.value = value; }

	reset() {
		super.reset();
		this.on = undefined;
	}
}

export class HTMLTextAreaElement extends Field {
	get value() { return this.written ?? this.textContent; }

	set value(value) {
		this.written = String(value);
		this.setSelectionRange(this.written.length, this.written.length);
	}

	setSelectionRange(start, end) {
		this.selectionStart = start;
		this.selectionEnd = end;
	}
}

export class HTMLButtonElement extends Field {
	get type() { return this.getAttribute('type') ?? 'submit'; }

	set type(value) { super.type = value; }

	get value() { return super.value; }

	set value(value) { super.value = value; }
}

class Option extends Element {
	constructor(text, value) {
		super('option');

		if (text !== undefined) {
			this.textContent = text;
		}

		if (value !== undefined) {
			this.setAttribute('value', value);
		}
	}

	get value() { return this.getAttribute('value') ?? this.textContent; }

	get selected() {
		const select = this.closest('select');

		return select?.multiple ? this.on ?? this.hasAttribute('selected') : select?.selectedOptions[0] === this;
	}

	set selected(on) { this.on = Boolean(on); }
}

export class HTMLSelectElement extends Field {
	get options() { return this.querySelectorAll('option'); }

	get selectedOptions() {
		if (this.multiple) {
			return this.options.filter((option) => option.selected);
		}

		if (this.picked === null) {
			return [];
		}

		const all = this.options;
		const option = all.includes(this.picked) ? this.picked : all.find((one) => one.hasAttribute('selected')) ?? all[0];

		return option ? [option] : [];
	}

	get value() { return this.selectedOptions[0]?.value ?? ''; }

	/** With a value which the list does not have nothing is selected, as in the browser. */
	set value(value) { this.picked = this.options.find((option) => option.value === String(value)) ?? null; }

	set selectedIndex(index) { this.picked = this.options[index]; }

	reset() { this.picked = undefined; }
}

reflect(HTMLSelectElement.prototype, ['multiple'], 'flag');

export class HTMLFormElement extends Linked {
	get elements() {
		return this.getRoot().querySelectorAll('input, select, textarea, button').filter((field) => field.form === this);
	}

	get action() { return this.address('action'); }

	reset() {
		this.dispatchEvent(new Event('reset', { bubbles: true, cancelable: true }));
		this.elements.forEach((field) => field.reset());
	}

	/** For the tests: `submitted` has the arguments. */
	submit(...args) {
		this.submitted = args;
	}

	/** As the submit button does it: the form is sent when no listener stops it. */
	requestSubmit() {
		const event = new Event('submit', { bubbles: true, cancelable: true });

		this.dispatchEvent(event);

		if (!event.defaultPrevented) {
			this.submit();
		}

		return event;
	}
}

export class HTMLDialogElement extends Element {
	show() { this.open = true; }

	showModal() {
		this.open = true;
		this.modal = true;
	}

	close(value) {
		this.open = false;
		this.modal = false;
		this.returnValue = value;
		this.dispatchEvent(new Event('close'));
	}

	getBoundingClientRect() { return { left: 100, right: 300, top: 100, bottom: 300 }; }
}

reflect(HTMLDialogElement.prototype, ['open'], 'flag');

class Template extends Element {
	constructor() {
		super('template');
		this.content = new Fragment();
	}

	get innerHTML() { return ''; }

	set innerHTML(html) { this.content.replaceChildren(...parse(html)); }
}

const CLASSES = {
	input: HTMLInputElement, textarea: HTMLTextAreaElement, button: HTMLButtonElement, select: HTMLSelectElement, form: HTMLFormElement,
	dialog: HTMLDialogElement, a: Linked, img: Linked, iframe: Linked,
};

const createElement = (name) => {
	const tag = name.toLowerCase();

	if (tag === 'option') {
		return new Option();
	}

	return tag === 'template' ? new Template() : new (CLASSES[tag] ?? Element)(tag);
};

const ATTRIBUTE = /([^\s=>/]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>"']+)))?/g;

/** HTML as nodes: the well-formed HTML of a test, every element is closed. */
const parse = (html) => {
	const token = /<!--[\s\S]*?-->|<!doctype[^>]*>|<\/([a-z][\w-]*)\s*>|<([a-z][\w-]*)((?:\s+[^\s=>/]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>"']+))?)*)\s*\/?>|[^<]+|</gi;
	const top = new Fragment();
	const open = [top];
	let found;

	while ((found = token.exec(html))) {
		const [all, closed, opened, attributes] = found;

		if (closed) {
			if (open.at(-1).tagName !== closed.toUpperCase()) {
				throw new Error(`</${closed}> closes ${open.at(-1).tagName} in the HTML of the test.`);
			}

			open.pop();
		} else if (opened) {
			const tag = opened.toLowerCase();
			const element = createElement(tag);

			for (const [, name, double, single, bare] of attributes.matchAll(ATTRIBUTE)) {
				element.setAttribute(name, decode(double ?? single ?? bare ?? ''));
			}

			open.at(-1).append(element);

			if (RAW.has(tag)) {
				const end = html.indexOf(`</${tag}>`, token.lastIndex);

				if (end > token.lastIndex) {
					element.append(decode(html.slice(token.lastIndex, end)));
				}

				token.lastIndex = end + tag.length + 3;
			} else if (!VOID.has(tag) && !all.endsWith('/>')) {
				open.push(element);
			}
		} else if (!all.startsWith('<!')) {
			open.at(-1).append(decode(all));
		}
	}

	if (open.length > 1) {
		throw new Error(`${open.at(-1).tagName} is not closed in the HTML of the test.`);
	}

	return [...top.childNodes];
};

export class Document extends Node {
	constructor(html = '') {
		super();
		this.documentElement = createElement('html');
		this.head = createElement('head');
		this.body = createElement('body');
		this.documentElement.append(this.head, this.body);
		this.append(this.documentElement);
		this.body.append(...parse(html));
		this.readyState = 'complete';
		this.hidden = false;
		this.title = '';
		this.focused = null;
		this.baseURI = 'http://localhost/';
	}

	get activeElement() {
		return this.focused?.isConnected ? this.focused : this.body;
	}

	createElement(tag) { return createElement(tag); }

	createElementNS(space, tag) { return createElement(tag); }

	createTextNode(text) { return new Text(text); }

	importNode(node, deep) { return node.cloneNode(deep); }

	getElementById(id) { return this.querySelectorAll('*').find((element) => element.id === String(id)) ?? null; }
}

/** The classes of the DOM, which a script knows by their names. */
export const classes = {
	Element, HTMLElement: Element, HTMLInputElement, HTMLTextAreaElement, HTMLButtonElement, HTMLSelectElement, HTMLFormElement, HTMLDialogElement,
	Option, Event, CustomEvent,
	HTMLFieldSetElement: class {}, HTMLOutputElement: class {}, HTMLObjectElement: class {},
	DOMParser: class {
		parseFromString(html) { return new Document(html.replace(/^[\s\S]*<body[^>]*>|<\/body>[\s\S]*$/gi, '')); }
	},
	FormData: class {
		constructor(form) {
			this.fields = (form?.elements ?? [])
				.filter((field) => field.name && !field.disabled && field.tagName !== 'BUTTON' && (!/^(checkbox|radio)$/.test(field.type) || field.checked))
				.map((field) => [field.name, field.value]);
		}

		append(name, value) { this.fields.push([name, value]); }

		forEach(callback) { this.fields.forEach(([name, value]) => callback(value, name)); }
	},
};
