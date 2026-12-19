/**
 * A small DOM for the tests of the scripts of the forum in Node: only what those scripts use (no package of npm is needed). The markup
 * which a script writes with innerHTML is kept as a text, not parsed; a selector is a list of tag, #id and .class parts with " " and ">".
 */

class Text {
	constructor(data) {
		this.data = String(data);
		this.parentElement = null;
	}

	get textContent() {
		return this.data;
	}
}

const matchesPart = (element, part) => {
	const [, tag, rest] = /^([a-z*]*)(.*)$/i.exec(part);
	const pieces = rest.match(/[#.][\w-]+/g) ?? [];

	if (pieces.join('') !== rest) {
		throw new Error(`The DOM of the tests does not know the selector "${part}".`);
	}

	return (!tag || tag === '*' || element.tagName === tag.toUpperCase())
		&& pieces.every((piece) => (piece[0] === '#' ? element.id === piece.slice(1) : element.classList.contains(piece.slice(1))));
};

const matches = (element, parts) => {
	const part = parts.at(-1);

	if (!matchesPart(element, part)) {
		return false;
	}

	if (parts.length === 1) {
		return true;
	}

	if (parts.at(-2) === '>') {
		return Boolean(element.parentElement) && matches(element.parentElement, parts.slice(0, -2));
	}

	for (let above = element.parentElement; above; above = above.parentElement) {
		if (matches(above, parts.slice(0, -1))) {
			return true;
		}
	}

	return false;
};

export class Element {
	constructor(tag) {
		this.tagName = tag.toUpperCase();
		this.childNodes = [];
		this.parentElement = null;
		this.attributes = {};
		this.dataset = {};
		this.style = {};
		this.id = '';
		this.className = '';
		this.disabled = false;
		this.listeners = {};
		this.markup = '';
	}

	get classList() {
		const names = () => this.className.split(/\s+/).filter(Boolean);

		return {
			contains: (name) => names().includes(name),
			add: (...added) => { this.className = [...new Set([...names(), ...added])].join(' '); },
			remove: (...removed) => { this.className = names().filter((name) => !removed.includes(name)).join(' '); },
		};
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
		this.replaceChildren(String(text));
	}

	set innerHTML(html) {
		this.replaceChildren();
		this.markup = html;
	}

	insert(index, nodes) {
		const added = nodes.map((node) => (node instanceof Element || node instanceof Text ? node : new Text(node)));

		added.forEach((node) => {
			node.parentElement?.drop(node);
			node.parentElement = this;
		});
		this.childNodes.splice(index, 0, ...added);
	}

	drop(node) {
		this.childNodes = this.childNodes.filter((other) => other !== node);
		node.parentElement = null;
	}

	append(...nodes) {
		this.insert(this.childNodes.length, nodes);
	}

	prepend(...nodes) {
		this.insert(0, nodes);
	}

	before(...nodes) {
		this.parentElement.insert(this.parentElement.childNodes.indexOf(this), nodes);
	}

	replaceWith(...nodes) {
		const parent = this.parentElement;
		const index = parent.childNodes.indexOf(this);

		parent.drop(this);
		parent.insert(index, nodes);
	}

	remove() {
		this.parentElement?.drop(this);
	}

	replaceChildren(...nodes) {
		this.markup = '';
		[...this.childNodes].forEach((node) => this.drop(node));
		this.append(...nodes);
	}

	setAttribute(name, value) {
		this.attributes[name] = String(value);
	}

	getAttribute(name) {
		return this.attributes[name] ?? null;
	}

	querySelectorAll(selector) {
		const parts = selector.trim().split(/\s+/);
		const found = [];
		const walk = (element) => element.children.forEach((child) => {
			if (matches(child, parts)) {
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

	addEventListener(type, listener) {
		(this.listeners[type] ??= []).push(listener);
	}

	/** A click, as the browser does it (none on a disabled button): resolves when the listeners are done. */
	async click() {
		if (this.disabled) {
			return;
		}

		const event = { currentTarget: this, target: this, preventDefault() {}, stopPropagation() {} };

		await Promise.all((this.listeners.click ?? []).map((listener) => listener(event)));
	}
}

/** A document with the elements of a page: {id: tag}. */
export function createDocument(elements) {
	const body = new Element('body');

	Object.entries(elements).forEach(([id, tag]) => {
		const element = new Element(tag);

		element.id = id;
		body.append(element);
	});

	return {
		readyState: 'complete',
		body,
		createElement: (tag) => new Element(tag),
		getElementById: (id) => body.querySelectorAll('*').find((element) => element.id === id) ?? null,
		querySelectorAll: (selector) => body.querySelectorAll(selector),
		addEventListener() {},
	};
}
