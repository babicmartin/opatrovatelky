(function () {
	var formSelector = '.js-autosave-form';
	var controlSelector = '.js-autosave-control';
	var defaultBorder = '1px solid #CED4DA';
	var savedBorder = '2px solid #8A2062';
	var errorBorder = '2px solid #dc3545';
	var datepickerDuplicateWindowMs = 1200;
	var contextByFormClass = {
		'agency-update-form': 'agency.update',
		'partner-update-form': 'partner.update',
		'babysitter-main-form': 'babysitter.main',
		'babysitter-address-form': 'babysitter.address',
		'babysitter-education-form': 'babysitter.education',
		'babysitter-profile-form': 'babysitter.profile',
		'babysitter-pdf-form': 'babysitter.pdf',
		'babysitter-work-profile-form': 'babysitter.workProfile',
		'family-short-info-form': 'family.shortInfo',
		'family-info-form': 'family.info',
		'family-address-form': 'family.address',
		'turnus-update-form': 'turnus.update',
		'turnus-status-a1-form': 'turnus.statusA1',
		'todo-update-form': 'todo.update',
		'proposal-update-form': 'proposal.update',
		'missing-registry-form': 'missingRegistry.row',
		'country-update-form': 'country.update',
		'translation-update-form': 'translation.update',
		'user-profile-update-form': 'user.profile',
		'user-access-update-form': 'user.access',
		'babysitter-document-form': 'documents.babysitter',
		'family-document-form': 'documents.family',
		'agency-document-form': 'documents.agency',
		'partner-document-form': 'documents.partner',
		'turnus-document-form': 'documents.turnus'
	};

	function isAutosaveControl(control) {
		return control instanceof HTMLElement && control.matches(controlSelector);
	}

	function findAutosaveControl(target) {
		if (!(target instanceof HTMLElement)) {
			return null;
		}

		if (isAutosaveControl(target)) {
			return target;
		}

		var wrapper = target.closest(controlSelector);
		if (wrapper && target.matches('input, select, textarea')) {
			return target;
		}

		return null;
	}

	function markControl(control, border) {
		control.style.border = border;
	}

	function resetControl(control) {
		window.setTimeout(function () {
			markControl(control, defaultBorder);
		}, 2000);
	}

	function getFormContext(form) {
		if (form.dataset.autosaveContext) {
			return form.dataset.autosaveContext;
		}

		for (var className in contextByFormClass) {
			if (Object.prototype.hasOwnProperty.call(contextByFormClass, className) && form.classList.contains(className)) {
				return contextByFormClass[className];
			}
		}

		return '';
	}

	function getFieldName(control) {
		if (!control.name) {
			return '';
		}

		return control.name.replace(/\[\]$/, '');
	}

	function getControlValue(control) {
		if (control.type === 'checkbox') {
			return control.name && control.name.indexOf('[]') !== -1
				? control.value
				: (control.checked ? '1' : '0');
		}

		if (control.type === 'radio') {
			return control.checked ? control.value : '';
		}

		return control.value;
	}

	function isAutosaveDatepickerControl(control) {
		return isAutosaveControl(control) && control.matches('input.datepicker');
	}

	function getTimestamp() {
		return Date.now ? Date.now() : new Date().getTime();
	}

	function wasDatepickerSubmittedRecently(control) {
		var previousValue = control.dataset.autosaveDatepickerValue || '';
		var previousTime = parseInt(control.dataset.autosaveDatepickerTime || '0', 10);

		return previousValue === getControlValue(control)
			&& getTimestamp() - previousTime < datepickerDuplicateWindowMs;
	}

	function markDatepickerSubmitted(control) {
		control.dataset.autosaveDatepickerValue = getControlValue(control);
		control.dataset.autosaveDatepickerTime = String(getTimestamp());
	}

	function appendHiddenFields(form, formData) {
		Array.prototype.forEach.call(form.querySelectorAll('input[type="hidden"]'), function (hidden) {
			if (hidden.name) {
				formData.append(hidden.name, hidden.value);
			}
		});
	}

	function buildPartialFormData(form, control, context) {
		var fieldName = getFieldName(control);
		if (!context || !fieldName) {
			return new FormData(form);
		}

		var formData = new FormData();
		appendHiddenFields(form, formData);
		formData.set('_do', 'autosavePartial');
		formData.set('__autosave_context', context);
		formData.set('__autosave_field', fieldName);
		formData.set('__autosave_value', getControlValue(control));

		if (control.type === 'checkbox') {
			formData.set('__autosave_checked', control.checked ? '1' : '0');
			if (control.name.indexOf('[]') !== -1) {
				formData.set('__autosave_item_id', control.value);
			}
		}

		if (control.name && control.name.indexOf('[]') === -1) {
			formData.set(control.name, getControlValue(control));
		} else if (control.name && control.checked) {
			formData.append(control.name, control.value);
		}

		return formData;
	}

	function buildAutosaveRequest(form, control) {
		var context = getFormContext(form);
		if (!context) {
			return {
				body: new FormData(form),
				expectsJson: false,
				url: form.action
			};
		}

		return {
			body: buildPartialFormData(form, control, context),
			expectsJson: true,
			url: form.action
		};
	}

	function isJson(response) {
		return (response.headers.get('content-type') || '').indexOf('application/json') !== -1;
	}

	/*
	 * The login ended while the page was open, see AdminPresenter::startup(). The page stays as it is,
	 * so the user can still read what was not saved.
	 */
	function showSignedOutMessage() {
		if (document.getElementById('autosave-signed-out')) {
			return;
		}

		var message = document.createElement('div');
		message.id = 'autosave-signed-out';
		message.className = 'alert alert-danger';
		message.setAttribute('role', 'alert');
		message.style.cssText = 'position:fixed;top:20px;left:50%;transform:translateX(-50%);z-index:2000;max-width:90vw;box-shadow:0 4px 16px rgba(0,0,0,.25)';
		message.textContent = 'Boli ste odhlásený, prihláste sa znova. Posledná zmena sa neuložila. ';

		var button = document.createElement('button');
		button.type = 'button';
		button.className = 'btn btn-danger btn-sm';
		button.textContent = 'Prihlásiť sa';
		button.addEventListener('click', function () {
			window.location.reload(); // the server sends a signed-out user to the login and then back to this page
		});

		message.appendChild(button);
		document.body.appendChild(message);
	}

	function getControlState(control) {
		return getControlValue(control) + '|' + String(control.checked);
	}

	/*
	 * A field changed while another one is being saved waits for its turn, otherwise its value
	 * would be lost without any notice.
	 */
	function queueControl(form, control) {
		if (form._autosaveControl === control && form._autosaveState === getControlState(control)) {
			return;
		}

		form._autosaveQueue = form._autosaveQueue || [];
		if (form._autosaveQueue.indexOf(control) === -1) {
			form._autosaveQueue.push(control);
		}
	}

	function submitForm(control) {
		var form = control.closest(formSelector);
		if (!form) {
			return;
		}

		if (form.dataset.autosaveSaving === '1') {
			queueControl(form, control);
			return;
		}

		form.dataset.autosaveSaving = '1';
		form._autosaveControl = control;
		form._autosaveState = getControlState(control);
		form.classList.remove('is-autosave-saved', 'is-autosave-error');
		form.classList.add('is-autosave-saving');
		markControl(control, savedBorder);
		var request = buildAutosaveRequest(form, control);

		fetch(request.url, {
			method: form.method || 'POST',
			body: request.body,
			headers: {
				'X-Requested-With': 'XMLHttpRequest',
				'Accept': 'application/json'
			},
			credentials: 'same-origin'
		}).then(function (response) {
			if (!response.ok) {
				throw new Error('Autosave failed.');
			}

			if (!isJson(response)) {
				if (!request.expectsJson) {
					return null;
				}

				throw new Error('Autosave did not return JSON.');
			}

			return response.json().then(function (payload) {
				if (payload && payload.signedOut === true) {
					showSignedOutMessage();
					throw new Error('The user is signed out.');
				}

				if (request.expectsJson && (!payload || payload.success !== true)) {
					throw new Error(payload && payload.message ? payload.message : 'Autosave was rejected.');
				}

				return payload;
			});
		}).then(function () {
			form.classList.remove('is-autosave-saving', 'is-autosave-error');
			form.classList.add('is-autosave-saved');
			markControl(control, savedBorder);
			resetControl(control);
			if (control.classList.contains('updateSelectReload')) {
				form._autosaveReload = true;
			}
		}).catch(function () {
			form.classList.remove('is-autosave-saving', 'is-autosave-saved');
			form.classList.add('is-autosave-error');
			form._autosaveReload = false; // a reload would hide the error and drop the unsaved value
			markControl(control, errorBorder);
		}).finally(function () {
			form.dataset.autosaveSaving = '0';
			if (form._autosavePendingDatepickerControl instanceof HTMLElement) {
				var pendingDatepickerControl = form._autosavePendingDatepickerControl;
				form._autosavePendingDatepickerControl = null;
				submitDatepickerControl(pendingDatepickerControl);
			}

			if (form.dataset.autosaveSaving === '1') {
				return; // the waiting date is being saved now, the rest follows after it
			}

			if (form._autosaveQueue && form._autosaveQueue.length > 0) {
				submitForm(form._autosaveQueue.shift());
				return;
			}

			if (form._autosaveReload) {
				window.location.reload();
			}
		});
	}

	function submitDatepickerControl(control) {
		var form = control.closest(formSelector);
		if (!form || !isAutosaveDatepickerControl(control)) {
			return;
		}

		if (form.dataset.autosaveSaving === '1') {
			form._autosavePendingDatepickerControl = control;
			return;
		}

		if (wasDatepickerSubmittedRecently(control)) {
			return;
		}

		markDatepickerSubmitted(control);
		submitForm(control);
	}

	document.addEventListener('change', function (event) {
		var control = findAutosaveControl(event.target);
		if (control) {
			if (isAutosaveDatepickerControl(control)) {
				submitDatepickerControl(control);
				return;
			}

			submitForm(control);
		}
	});

	/*
	 * A form without a submit button is saved field by field only. Enter in its text field
	 * fires "change", which saves the field; the browser must not send the whole form as well.
	 */
	document.addEventListener('submit', function (event) {
		var form = event.target;
		if (form instanceof HTMLFormElement && form.matches(formSelector) && !form.querySelector('[type="submit"]')) {
			event.preventDefault();
		}
	});

	document.addEventListener('focusout', function (event) {
		var control = findAutosaveControl(event.target);
		if (!control) {
			return;
		}

		if (control.matches('input[type="text"], input[type="date"], textarea')) {
			if (isAutosaveDatepickerControl(control)) {
				submitDatepickerControl(control);
				return;
			}

			submitForm(control);
		}
	});

	if (window.jQuery && window.jQuery.fn.datepicker) {
		function createDatepickerCallback(previousCallback) {
			var callback = function () {
				var result;

				if (typeof previousCallback === 'function') {
					result = previousCallback.apply(this, arguments);
				}

				submitDatepickerControl(this);

				return result;
			};

			callback.autosaveWrapped = true;

			return callback;
		}

		function wrapDatepickerCallback($control, optionName) {
			var currentCallback = $control.datepicker('option', optionName);
			if (currentCallback && currentCallback.autosaveWrapped === true) {
				return;
			}

			$control.datepicker('option', optionName, createDatepickerCallback(currentCallback));
		}

		function ensureAutosaveDatepicker($, control) {
			var $control;

			if (!isAutosaveDatepickerControl(control)) {
				return;
			}

			$control = $(control);
			if (!$control.data('datepicker') && !control.classList.contains('hasDatepicker')) {
				$control.datepicker({
					changeMonth: true,
					changeYear: true,
					dateFormat: 'dd.mm.yy'
				});
			}

			wrapDatepickerCallback($control, 'onSelect');
			wrapDatepickerCallback($control, 'onClose');
		}

		function installAutosaveDatepickers($, root) {
			$(formSelector + ' ' + controlSelector + '.datepicker', root || document).each(function () {
				ensureAutosaveDatepicker($, this);
			});
		}

		window.jQuery(function ($) {
			installAutosaveDatepickers($, document);
		});

		document.addEventListener('focusin', function (event) {
			var control = findAutosaveControl(event.target);
			if (control && isAutosaveDatepickerControl(control)) {
				ensureAutosaveDatepicker(window.jQuery, control);
			}
		});
	}
})();
