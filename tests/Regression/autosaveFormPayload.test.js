const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

class FakeClassList {
	constructor(classes = []) {
		this.classes = new Set(classes);
	}

	add(...classes) {
		classes.forEach((className) => this.classes.add(className));
	}

	remove(...classes) {
		classes.forEach((className) => this.classes.delete(className));
	}

	contains(className) {
		return this.classes.has(className);
	}
}

class FakeElement {
	constructor(tagName, options = {}) {
		this.tagName = tagName.toUpperCase();
		this.type = options.type || '';
		this.name = options.name || '';
		this.value = options.value || '';
		this.checked = Boolean(options.checked);
		this.dataset = options.dataset || {};
		this.style = {};
		this.classList = new FakeClassList(options.classes || []);
		this._controls = options.controls || [];
		this._parentForm = options.parentForm || null;
		this.action = options.action || 'https://example.test/save';
		this.method = options.method || 'POST';
	}

	matches(selector) {
		return selector.split(',').some((rawSelector) => {
			const item = rawSelector.trim();
			if (item === '.js-autosave-control' || item === '.js-autosave-form') {
				return this.classList.contains(item.slice(1));
			}
			if (item === 'input' || item === 'select' || item === 'textarea') {
				return this.tagName.toLowerCase() === item;
			}
			if (item === 'input[type="text"]') {
				return this.tagName === 'INPUT' && this.type === 'text';
			}
			if (item === 'input[type="date"]') {
				return this.tagName === 'INPUT' && this.type === 'date';
			}
			if (item === 'textarea') {
				return this.tagName === 'TEXTAREA';
			}

			return false;
		});
	}

	closest(selector) {
		if (selector === '.js-autosave-form') {
			return this._parentForm;
		}
		if (selector === '.js-autosave-control' && this.classList.contains('js-autosave-control')) {
			return this;
		}

		return null;
	}

	querySelector(selector) {
		assert.equal(selector, '[type="submit"]');

		return this._controls.find((control) => control.type === 'submit') || null;
	}

	querySelectorAll(selector) {
		if (selector === 'input[type="hidden"]') {
			return this._controls.filter((control) => control.tagName === 'INPUT' && control.type === 'hidden');
		}

		return [];
	}
}

class FakeFormData {
	constructor(form = null) {
		this.values = new Map();
		if (form && Array.isArray(form._controls)) {
			form._controls.forEach((control) => {
				if (control.name) {
					this.append(control.name, control.value);
				}
			});
		}
	}

	append(name, value) {
		const values = this.values.get(name) || [];
		values.push(String(value));
		this.values.set(name, values);
	}

	set(name, value) {
		this.values.set(name, [String(value)]);
	}

	get(name) {
		const values = this.values.get(name) || [];

		return values.length > 0 ? values[0] : null;
	}

	getAll(name) {
		return this.values.get(name) || [];
	}
}

function loadAutosaveForm(fetchImpl, onReload = () => {}, messages = []) {
	const listeners = {};
	const context = {
		console,
		HTMLElement: FakeElement,
		HTMLFormElement: FakeElement,
		FormData: FakeFormData,
		fetch: fetchImpl,
		document: {
			addEventListener: (type, callback) => {
				listeners[type] = callback;
			},
			getElementById: (id) => messages.find((message) => message.id === id) || null,
			createElement: () => {
				const element = {
					style: {},
					children: [],
					setAttribute: () => {},
					addEventListener: (type, callback) => { element[type] = callback; },
					appendChild: (child) => element.children.push(child),
				};

				return element;
			},
			body: { appendChild: (message) => messages.push(message) },
		},
		window: {
			setTimeout: (callback) => callback(),
			location: {
				reload: onReload,
			},
		},
	};
	context.globalThis = context;

	const source = fs.readFileSync(path.join(__dirname, '../../www/js/autosaveForm.js'), 'utf8');
	vm.runInNewContext(source, context, { filename: 'autosaveForm.js' });

	return listeners;
}

function createForm(options = {}) {
	const form = new FakeElement('form', {
		action: 'https://example.test/admin/update/42',
		classes: options.classes || ['js-autosave-form'],
		dataset: options.dataset || {},
		method: 'POST',
	});
	const id = new FakeElement('input', { type: 'hidden', name: 'id', value: options.id || '42' });
	const token = new FakeElement('input', { type: 'hidden', name: '_token_', value: 'csrf-token' });
	form._controls = [id, token];

	return form;
}

async function dispatchChange(listener, control) {
	listener({ target: control });
	await new Promise((resolve) => setImmediate(resolve));
}

async function testPartialTextPayload() {
	let request = null;
	const listeners = loadAutosaveForm((url, options) => {
		request = { url, options };
		return Promise.resolve({
			ok: true,
			headers: { get: () => 'application/json' },
			json: () => Promise.resolve({ success: true }),
		});
	});
	const form = createForm({ dataset: { autosaveContext: 'babysitter.main' } });
	const control = new FakeElement('textarea', {
		name: 'notice',
		value: 'New notice',
		classes: ['js-autosave-control'],
		parentForm: form,
	});
	form._controls.push(control);

	await dispatchChange(listeners.change, control);

	assert.equal(request.url, 'https://example.test/admin/update/42');
	assert.equal(request.options.headers['X-Requested-With'], 'XMLHttpRequest');
	assert.equal(request.options.body.get('_do'), 'autosavePartial');
	assert.equal(request.options.body.get('__autosave_context'), 'babysitter.main');
	assert.equal(request.options.body.get('__autosave_field'), 'notice');
	assert.equal(request.options.body.get('__autosave_value'), 'New notice');
	assert.equal(request.options.body.get('id'), '42');
	assert.equal(request.options.body.get('notice'), 'New notice');
	assert.equal(form.dataset.autosaveSaving, '0');
	assert.equal(form.classList.contains('is-autosave-saved'), true);
}

async function testPartialCheckboxArrayPayload() {
	let request = null;
	const listeners = loadAutosaveForm((url, options) => {
		request = { url, options };
		return Promise.resolve({
			ok: true,
			headers: { get: () => 'application/json' },
			json: () => Promise.resolve({ success: true }),
		});
	});
	const form = createForm({ classes: ['js-autosave-form', 'babysitter-profile-form'] });
	const control = new FakeElement('input', {
		type: 'checkbox',
		name: 'diseaseIds[]',
		value: '7',
		checked: true,
		classes: ['js-autosave-control'],
		parentForm: form,
	});
	form._controls.push(control);

	await dispatchChange(listeners.change, control);

	assert.equal(request.options.body.get('__autosave_context'), 'babysitter.profile');
	assert.equal(request.options.body.get('__autosave_field'), 'diseaseIds');
	assert.equal(request.options.body.get('__autosave_value'), '7');
	assert.equal(request.options.body.get('__autosave_checked'), '1');
	assert.equal(request.options.body.get('__autosave_item_id'), '7');
	assert.deepEqual(request.options.body.getAll('diseaseIds[]'), ['7']);
}

async function testLegacyFallbackPayload() {
	let request = null;
	const listeners = loadAutosaveForm((url, options) => {
		request = { url, options };
		return Promise.resolve({
			ok: true,
			headers: { get: () => 'text/html' },
			json: () => Promise.reject(new Error('Legacy request must not parse JSON.')),
		});
	});
	const form = createForm({ classes: ['js-autosave-form'], dataset: {}, id: '77' });
	const control = new FakeElement('input', {
		type: 'text',
		name: 'notice',
		value: 'Legacy notice',
		classes: ['js-autosave-control'],
		parentForm: form,
	});
	form._controls.push(control);

	await dispatchChange(listeners.change, control);

	assert.equal(request.options.body.get('id'), '77');
	assert.equal(request.options.body.get('notice'), 'Legacy notice');
	assert.equal(request.options.body.get('__autosave_context'), null);
	assert.equal(form.classList.contains('is-autosave-saved'), true);
}

/** Requests stay open until the test answers them, like on a slow connection. */
function createSlowServer() {
	const requests = [];

	return {
		requests,
		fetch: (url, options) => new Promise((resolve) => {
			requests.push({
				field: options.body.get('__autosave_field'),
				value: options.body.get('__autosave_value'),
				answer: (success = true) => {
					resolve({
						ok: true,
						headers: { get: () => 'application/json' },
						json: () => Promise.resolve({ success }),
					});

					return new Promise((done) => setTimeout(done, 5));
				},
			});
		}),
	};
}

function addText(form, name, value, classes = []) {
	const control = new FakeElement('input', { type: 'text', name, value, classes: ['js-autosave-control', ...classes], parentForm: form });
	form._controls.push(control);

	return control;
}

async function testFieldsChangedDuringSavingAreSavedInTurn() {
	const server = createSlowServer();
	const listeners = loadAutosaveForm(server.fetch);
	const form = createForm({ dataset: { autosaveContext: 'agency.update' } });
	const street = addText(form, 'street', 'Main');
	const number = addText(form, 'streetNumber', '12');
	const city = addText(form, 'city', 'Vienna');

	for (const control of [street, number, city]) {
		listeners.change({ target: control });
		listeners.focusout({ target: control });
	}
	assert.deepEqual(server.requests.map((request) => request.field), ['street'], 'one request at a time, focusout does not repeat it');

	await server.requests[0].answer();
	await server.requests[1].answer(false);
	assert.equal(form.classList.contains('is-autosave-error'), false, 'the next field is being saved already');
	assert.equal(number.style.border, '2px solid #dc3545', 'a refused field stays marked');
	await server.requests[2].answer();
	assert.deepEqual(server.requests.map((request) => [request.field, request.value]), [['street', 'Main'], ['streetNumber', '12'], ['city', 'Vienna']]);
}

async function testFieldChangedAgainDuringItsOwnSavingIsSavedAgain() {
	const server = createSlowServer();
	const listeners = loadAutosaveForm(server.fetch);
	const street = addText(createForm({ dataset: { autosaveContext: 'agency.update' } }), 'street', 'Main');

	listeners.change({ target: street });
	street.value = 'Main Street';
	listeners.change({ target: street });
	await server.requests[0].answer();
	await server.requests[1].answer();

	assert.deepEqual(server.requests.map((request) => request.value), ['Main', 'Main Street']);
}

async function testReloadWaitsForTheQueueAndIsCancelledByAnError() {
	for (const lastSucceeds of [true, false]) {
		let reloads = 0;
		const server = createSlowServer();
		const listeners = loadAutosaveForm(server.fetch, () => { reloads += 1; });
		const form = createForm({ dataset: { autosaveContext: 'family.info' } });

		listeners.change({ target: addText(form, 'type', '2', ['updateSelectReload']) });
		listeners.change({ target: addText(form, 'phone', '0900') });
		await server.requests[0].answer();
		assert.equal(reloads, 0, 'a reload would cancel the waiting field');
		await server.requests[1].answer(lastSucceeds);
		assert.equal(reloads, lastSucceeds ? 1 : 0);
	}
}

async function testSignedOutUserIsToldThatNothingWasSaved() {
	// With a context the script waits for JSON; a form without one is sent whole and its answer was not read at all.
	for (const autosaveContext of ['agency.update', undefined]) {
		const messages = [];
		let reloads = 0;
		const listeners = loadAutosaveForm(() => Promise.resolve({
			ok: true,
			headers: { get: () => 'application/json; charset=utf-8' },
			json: () => Promise.resolve({ signedOut: true, redirect: '/login/?storeRequestId=abcde' }),
		}), () => { reloads += 1; }, messages);
		const form = createForm({ dataset: autosaveContext ? { autosaveContext } : {} });
		const street = addText(form, 'street', 'Main');
		const city = addText(form, 'city', 'Vienna');

		await dispatchChange(listeners.change, street);
		await dispatchChange(listeners.change, city);

		assert.equal(street.style.border, '2px solid #dc3545');
		assert.equal(form.classList.contains('is-autosave-saved'), false);
		assert.equal(messages.length, 1, 'the message is shown once');
		assert.match(messages[0].textContent, /Boli ste odhlásený, prihláste sa znova/);
		assert.equal(reloads, 0, 'the unsaved value stays on the page until the user leaves it');
		messages[0].children[0].click();
		assert.equal(reloads, 1);
	}
}

async function testRefusedFieldShowsNoSignedOutMessage() {
	const messages = [];
	const listeners = loadAutosaveForm(() => Promise.resolve({
		ok: true,
		headers: { get: () => 'application/json' },
		json: () => Promise.resolve({ success: false, message: 'Refused' }),
	}), () => {}, messages);

	await dispatchChange(listeners.change, addText(createForm({ dataset: { autosaveContext: 'agency.update' } }), 'street', 'Main'));

	assert.equal(messages.length, 0);
}

function testEnterDoesNotSendAWholeAutosaveForm() {
	const listeners = loadAutosaveForm(() => assert.fail('submit must not save anything'));
	const isPrevented = (form) => {
		let prevented = false;
		listeners.submit({ target: form, preventDefault: () => { prevented = true; } });

		return prevented;
	};
	const withButton = createForm();
	withButton._controls.push(new FakeElement('input', { type: 'submit', name: 'save' }));

	assert.equal(isPrevented(createForm()), true);
	assert.equal(isPrevented(withButton), false, 'forms with their own button keep working');
	assert.equal(isPrevented(createForm({ classes: ['other-form'] })), false);
}

(async () => {
	await testFieldsChangedDuringSavingAreSavedInTurn();
	await testFieldChangedAgainDuringItsOwnSavingIsSavedAgain();
	await testReloadWaitsForTheQueueAndIsCancelledByAnError();
	testEnterDoesNotSendAWholeAutosaveForm();
	await testSignedOutUserIsToldThatNothingWasSaved();
	await testRefusedFieldShowsNoSignedOutMessage();
	await testPartialTextPayload();
	await testPartialCheckboxArrayPayload();
	await testLegacyFallbackPayload();
})();
