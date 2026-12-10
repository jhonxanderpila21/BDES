// Main JavaScript entry point bundled by Vite (vite.config.js) and loaded in resources/views/layouts/admin.blade.php and guest layouts.
// Initializes Alpine.js, shared modal open/close/reset utilities, dropdown managers, password visibility toggles, and required asterisk styling.

// Import Alpine.js core library for reactive declarative UI behavior across Blade templates and modals.
import Alpine from 'alpinejs';

// Expose Alpine globally so Blade scripts and resetModalForm() can inspect reactive x-data state via window.Alpine.$data().
window.Alpine = Alpine;

// Shared modal state, keyed by the modal's `name`/`id` prop.
window.ModalStore = window.ModalStore || {};

/**
 * Toggles CSS display visibility for every DOM element matching `[data-modal-name="<name>"]`.
 */
function setModalVisibility(name, visible) {
	// Iterate over all declarative named modal containers on the current page.
	document.querySelectorAll('[data-modal-name]').forEach((modal) => {
		if (modal.dataset.modalName === name) {
			// Show or hide the matching modal wrapper.
			modal.style.display = visible ? 'block' : 'none';
		}
	});
}

/**
 * Opens a named modal globally, updates ModalStore, and dispatches `modal:opened` for downstream listeners.
 */
window.openModal = function(name) {
	window.ModalStore[name] = true;
	setModalVisibility(name, true);
	// Notify listeners (such as password eye toggles & asterisk colorizer below) that new modal fields may now be visible.
	window.dispatchEvent(new CustomEvent('modal:opened', { detail: name }));
}

// Modal IDs that retain Blade `old()` select options when validation errors occur (`window.BDES_HAS_OLD_INPUT`).
const ADD_OLD_SELECT_MODALS = new Set([
	'add-asset-modal',
	'add-category-modal',
	'add-type-modal',
	'add-accessory-modal',
	'add-requirement-modal',
	'add-asset-need-modal',
	'add-report-modal',
	'add-user-modal',
	'add-location-modal',
]);

// Date input `name` attributes that should reset to today's local YYYY-MM-DD date when a modal form is cleared.
const TODAY_DATE_FIELDS = new Set([
	'purchase_date',
	'deployment_date',
	'return_date',
	'last_maintenance_date',
	'completion_date',
	'scheduled_date',
	'inspection_date',
	'reported_date',
]);

// Tailwind validation-error border/ring/background classes stripped when resetting modal inputs.
const ERROR_INPUT_CLASSES = [
	'border-red-300',
	'border-red-500',
	'border-red-600',
	'border-rose-500',
	'border-rose-600',
	'ring-1',
	'ring-red-300',
	'ring-red-500',
	'ring-rose-500',
	'bg-rose-50',
];

/**
 * Returns today's local calendar date formatted as `YYYY-MM-DD` for HTML `<input type="date">` defaults.
 */
function getLocalDateYMD() {
	const now = new Date();
	const yyyy = now.getFullYear();
	const mm = String(now.getMonth() + 1).padStart(2, '0');
	const dd = String(now.getDate()).padStart(2, '0');
	return `${yyyy}-${mm}-${dd}`;
}

/**
 * Clears HTML5 custom validity and Tailwind error highlight classes from an input/select/textarea element.
 */
function clearFieldErrorStyles(el) {
	if (!el) return;
	// Clear any constraint validation message set via setCustomValidity().
	if (typeof el.setCustomValidity === 'function') {
		el.setCustomValidity('');
	}
	// Remove red/rose border, ring, and background error utilities.
	el.classList.remove(...ERROR_INPUT_CLASSES);
	// Restore neutral gray border on standard inputs/selects/textareas if no border override is present.
	if (!el.classList.contains('border-gray-300') && !el.classList.contains('border-transparent') && el.type !== 'file' && el.type !== 'checkbox' && el.type !== 'radio') {
		el.classList.add('border-gray-300');
	}
}

/**
 * Determines the fallback clean default value for an input when no captured initial value exists.
 */
function getFallbackInputDefault(input, modalId) {
	// Respect explicit `data-default-value` attributes defined in Blade templates.
	if (input.hasAttribute('data-default-value')) {
		return input.getAttribute('data-default-value');
	}
	// Default Philippine country code prefix in the Add User modal phone field.
	if (input.id === 'add-user-phone' || (input.name === 'phone_number' && modalId === 'add-user-modal')) {
		return '+63';
	}
	// Default accessory stock count to '0' in the Add Accessory modal.
	if (input.name === 'quantity' && modalId === 'add-accessory-modal') {
		return '0';
	}
	// Default accessory unit cost to '0.00' in the Add Accessory modal.
	if (input.name === 'unit_cost' && modalId === 'add-accessory-modal') {
		return '0.00';
	}
	// Default general quantities and maintenance part quantities to '1'.
	if (input.name === 'quantity' || (input.id && input.id.endsWith('_part_qty'))) {
		return '1';
	}
	// Default maintenance part unit label to 'pcs'.
	if (input.id && input.id.endsWith('_part_unit')) {
		return 'pcs';
	}
	// Default operational requirement levels to '0'.
	if (input.name === 'current_level' || input.name === 'minimum_level') {
		return '0';
	}
	// Default preventive maintenance interval to 30 days.
	if (input.name === 'interval_days') {
		return '30';
	}
	// Default recognized operational date fields to today's local date.
	if (input.type === 'date' && TODAY_DATE_FIELDS.has(input.name)) {
		return getLocalDateYMD();
	}
	return '';
}

/**
 * Snapshots clean initial field values on page load so resetting a modal restores clean defaults rather than stale edits.
 */
function captureCleanModalDefaults() {
	// Skip capturing when Laravel flashed validation errors / old() input (set in layouts/admin.blade.php).
	if (window.BDES_HAS_OLD_INPUT) return;

	// Detect URL query parameters used when redirecting back to reopen the Add Asset modal with preselected taxonomy/location.
	let hasAddAssetQueryPrefill = false;
	try {
		const params = new URLSearchParams(window.location.search);
		hasAddAssetQueryPrefill = params.has('reopen_add_asset') ||
			params.has('selected_category_id') ||
			params.has('selected_type_id') ||
			params.has('selected_location_id');
	} catch (e) {}

	// Iterate over all standard and Alpine modal containers.
	document.querySelectorAll('[data-modal-name], [data-alpine-modal]').forEach((modal) => {
		const modalId = modal.id || modal.dataset.modalName || '';
		// Do not snapshot prefilled Add Asset query values as the modal's permanent clean defaults.
		if (modalId === 'add-asset-modal' && hasAddAssetQueryPrefill) {
			return;
		}

		// Record initial selectedIndex, checked state, or value directly on each field DOM node.
		modal.querySelectorAll('input, textarea, select').forEach((el) => {
			// Skip internal search filter inputs rendered by searchable-select-scripts.blade.php.
			if (el.closest('.bdes-searchable-select') && el.tagName === 'INPUT') return;
			if (el.tagName === 'SELECT') {
				el._bdesInitialIndex = el.selectedIndex;
			} else if (el.type === 'checkbox' || el.type === 'radio') {
				if (el.name === 'borrower_type') {
					el._bdesInitialChecked = el.value === 'personnel';
				} else {
					el._bdesInitialChecked = el.checked;
				}
			} else if (el.type !== 'hidden' && el.type !== 'file' && el.type !== 'submit' && el.type !== 'button' && el.type !== 'reset') {
				el._bdesInitialValue = el.value;
			}
		});
	});
}

/**
 * Dismisses active validation error toast notifications rendered in partials/flash-messages.blade.php (`#bdes-toast-container`).
 */
function dismissValidationToasts() {
	document.querySelectorAll('#bdes-toast-container .bdes-toast[role="alert"]').forEach((toast) => {
		const closeBtn = toast.querySelector('.bdes-toast-close');
		if (closeBtn) {
			// Trigger toast close animation/handler when close button exists.
			closeBtn.click();
		} else {
			toast.remove();
		}
	});
}

/**
 * Resets all form inputs, Alpine reactive properties, searchable selects, validation messages, and module-specific UI inside a modal or form.
 */
window.resetModalForm = function(target) {
	if (!target) return;

	// Resolve `target` (string modal name/id, child trigger element, or modal container element) to its modal/form container.
	let modal = target;
	if (typeof target === 'string') {
		modal = document.getElementById(target) || document.querySelector(`[data-modal-name="${target}"]`);
	} else if (target instanceof Element) {
		modal = target.closest('[data-modal-name], [data-alpine-modal]') || target.closest('.fixed.inset-0') || target;
	}
	if (!modal) return;

	const modalId = modal.id || modal.dataset?.modalName || '';
	// Detect standalone edit pages (e.g. non-modal `<form>` with PUT/PATCH) so reset restores server-rendered `defaultValue`s.
	const isStandalonePageForm = modal.tagName === 'FORM' && !modal.closest('[data-modal-name], [data-alpine-modal], .fixed.inset-0');

	// Close any open searchable dropdown panels inside this container (provided by partials/searchable-select-scripts.blade.php)
	modal.querySelectorAll('.bdes-searchable-select').forEach((wrapper) => {
		if (typeof wrapper._closePanel === 'function') {
			wrapper._closePanel();
		}
	});

	// Gather all `<form>` elements inside the modal, or fall back to the modal container itself.
	const forms = modal.tagName === 'FORM' ? [modal] : Array.from(modal.querySelectorAll('form'));
	const scopes = forms.length > 0 ? forms : [modal];

	scopes.forEach((scope) => {
		// Never reset GET filter/search forms when closing or interacting with containers.
		if (scope.tagName === 'FORM' && (scope.getAttribute('method') || '').toUpperCase() === 'GET') {
			return;
		}

		// Identify PUT/PATCH standalone edit forms so existing record values can be restored via defaultValue.
		const methodInput = scope.querySelector ? scope.querySelector('input[name="_method"]') : null;
		const isStandaloneEditForm = isStandalonePageForm && methodInput && ['PUT', 'PATCH'].includes((methodInput.value || '').toUpperCase());

		// 1. Reset Alpine.js reactive states inside the form/modal first so x-model stays in sync
		if (window.Alpine) {
			const alpineTargets = [
				...(scope.hasAttribute && scope.hasAttribute('x-data') ? [scope] : []),
				...Array.from(scope.querySelectorAll('[x-data]')),
			];
			alpineTargets.forEach((el) => {
				try {
					const data = window.Alpine.$data(el);
					if (!data) return;
					if ('files' in data) data.files = [];               // Receipt/document upload component file list
					if ('tooBig' in data) data.tooBig = [];             // Oversized file error list
					if ('tooMany' in data) data.tooMany = false;        // Max-file-count error flag
					if ('cost' in data) data.cost = '';                 // Cost input bound to receipt requirement UI
					if ('qty' in data) data.qty = 1;                    // Quantity input bound to Alpine state
					if ('borrowerType' in data) data.borrowerType = 'personnel'; // Deployment borrower toggle
				} catch (e) {}
			});
		}

		// 2. Standard text/number/date/email/password/tel/search/url inputs
		const inputs = scope.querySelectorAll(
			'input:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="reset"]):not([type="checkbox"]):not([type="radio"]):not([type="file"])'
		);
		inputs.forEach((input) => {
			// Clear the search query inside custom searchable-select wrappers.
			if (input.closest('.bdes-searchable-select')) {
				input.value = '';
				return;
			}

			// Restore standalone edit default, snapshotted clean modal default, or field-type fallback.
			if (isStandaloneEditForm && !window.BDES_HAS_OLD_INPUT) {
				input.value = input.defaultValue;
			} else if (typeof input._bdesInitialValue === 'string') {
				input.value = input._bdesInitialValue;
			} else {
				input.value = getFallbackInputDefault(input, modalId);
			}

			// Re-mask password fields if eye toggle revealed them
			if (input.dataset.eyeAttached && input.type === 'text') {
				input.type = 'password';
				const btn = input.parentNode?.querySelector('.password-eye-btn');
				if (btn) {
					const icon = btn.querySelector('i');
					if (icon) icon.className = 'fas fa-eye text-sm';
					btn.setAttribute('aria-label', 'Show password');
					btn.title = 'Show password';
				}
			}

			// Strip validation error styling from this input.
			clearFieldErrorStyles(input);
		});

		// Reset dynamic min/max constraints set during unsaved interaction
		if (modalId === 'add-requirement-modal') {
			scope.querySelector('#req_current_level')?.removeAttribute('max');
			scope.querySelector('#req_min_level')?.removeAttribute('max');
		}
		if (modalId === 'create-deployment-modal') {
			const expReturn = scope.querySelector('#create_expected_return_date');
			if (expReturn) expReturn.min = getLocalDateYMD();
		}

		// 3. Dynamic hidden inputs (clear dynamic foreign keys, preserve _token, _method, _form, type)
		const dynamicHiddenInputs = scope.querySelectorAll(
			'input[type="hidden"]:not([name="_token"]):not([name="_method"]):not([name="_form"]):not([data-permanent="true"])'
		);
		dynamicHiddenInputs.forEach((hiddenInput) => {
			const id = hiddenInput.id || '';
			const name = hiddenInput.name || '';
			if (id.includes('inspection_id') || id.includes('item_id') || name.includes('inspection_id')) {
				hiddenInput.value = '';
			}
		});

		// 4. Textareas
		scope.querySelectorAll('textarea').forEach((textarea) => {
			if (isStandaloneEditForm && !window.BDES_HAS_OLD_INPUT) {
				textarea.value = textarea.defaultValue;
			} else if (typeof textarea._bdesInitialValue === 'string') {
				textarea.value = textarea._bdesInitialValue;
			} else {
				textarea.value = textarea.hasAttribute('data-default-value') ? textarea.getAttribute('data-default-value') : '';
			}
			clearFieldErrorStyles(textarea);
		});

		// 5. Select dropdowns
		scope.querySelectorAll('select').forEach((select) => {
			// Unhide any options filtered out by cascading category/type JS handlers.
			Array.from(select.options).forEach((opt) => {
				opt.hidden = false;
				opt.style.display = '';
			});

			let defaultIndex = 0;
			if (isStandaloneEditForm && !window.BDES_HAS_OLD_INPUT) {
				const idx = Array.from(select.options).findIndex((opt) => opt.defaultSelected);
				defaultIndex = idx >= 0 ? idx : 0;
			} else if (typeof select._bdesInitialIndex === 'number' && select._bdesInitialIndex >= 0 && select._bdesInitialIndex < select.options.length) {
				defaultIndex = select._bdesInitialIndex;
			} else if (!(window.BDES_HAS_OLD_INPUT && ADD_OLD_SELECT_MODALS.has(modalId))) {
				for (let i = 0; i < select.options.length; i++) {
					const opt = select.options[i];
					if (opt.hasAttribute('selected') && !opt.disabled) {
						defaultIndex = i;
						break;
					}
				}
			}

			select.selectedIndex = defaultIndex;

			// Sync custom searchable-select UI (partials/searchable-select-scripts.blade.php) with the reset native <select>.
			if (typeof window.refreshSearchableSelect === 'function') {
				window.refreshSearchableSelect(select);
			}

			clearFieldErrorStyles(select);
		});

		// 6. Checkboxes and radio buttons
		scope.querySelectorAll('input[type="checkbox"], input[type="radio"]').forEach((checkable) => {
			let shouldCheck = false;
			if (checkable.hasAttribute('data-default-checked')) {
				shouldCheck = checkable.getAttribute('data-default-checked') === 'true';
			} else if (checkable.name === 'borrower_type') {
				shouldCheck = checkable.value === 'personnel';
			} else if (modalId === 'add-type-modal') {
				shouldCheck = false;
			} else if (typeof checkable._bdesInitialChecked === 'boolean') {
				shouldCheck = checkable._bdesInitialChecked;
			} else {
				shouldCheck = checkable.hasAttribute('checked');
			}
			checkable.checked = shouldCheck;
			checkable.indeterminate = false;
		});

		// 7. File inputs and receipt uploads
		scope.querySelectorAll('input[type="file"]').forEach((fileInput) => {
			fileInput.value = '';
			// Notify Alpine file-upload listeners that selected files were cleared.
			fileInput.dispatchEvent(new Event('change', { bubbles: true }));
			clearFieldErrorStyles(fileInput);
		});

		// Clear optional proof-of-cost receipt reference number inputs.
		scope.querySelectorAll('input[name="receipt_reference_number"]').forEach((ref) => {
			ref.value = '';
			clearFieldErrorStyles(ref);
		});

		// 8. Hide validation errors & temporary alerts without destroying child DOM nodes
		scope.querySelectorAll(
			'p.text-red-600, p.text-red-500, p.text-rose-600, p.text-rose-500, ' +
			'span.text-red-600:not(.required-asterisk), span.text-red-500:not(.required-asterisk), ' +
			'span.text-rose-600:not(.required-asterisk), span.text-rose-500:not(.required-asterisk), ' +
			'ul.text-red-600, .invalid-feedback, [data-error-message]'
		).forEach((el) => {
			// Preserve required field asterisks inside labels so `*` stays visible.
			if (
				el.classList.contains('required-asterisk') ||
				el.textContent.trim() === '*' ||
				el.closest('label')
			) {
				return;
			}
			// Clear text of dynamically populated plain-text error nodes, then hide the element.
			if (el.children.length === 0 && !el.id) {
				el.textContent = '';
			}
			el.classList.add('hidden');
		});

		// 9. Module-specific dynamic UI states inside forms
		// Reset live validation warnings and auto-filled username hint in the Add User modal (UserController).
		const nameError = scope.querySelector('#add-user-name-error');
		if (nameError) { nameError.textContent = ''; nameError.classList.add('hidden'); }
		const phoneError = scope.querySelector('#add-user-phone-error');
		if (phoneError) { phoneError.textContent = ''; phoneError.classList.add('hidden'); }
		const usernameHint = scope.querySelector('#add-user-username-hint');
		if (usernameHint) {
			usernameHint.innerHTML = '<span class="text-[11px] text-gray-500">Auto-filled from Phone Number.</span>';
		}
		const addUserSubmitBtn = scope.querySelector('#add-user-submit-btn');
		if (addUserSubmitBtn) {
			addUserSubmitBtn.disabled = false;
			addUserSubmitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
		}

		// Re-enable Return modal submit button when resetting generic return form.
		const returnSubmitBtn = scope.querySelector('#submit_return_btn');
		if (returnSubmitBtn && scope.querySelector('#generic_deployment_select')) {
			returnSubmitBtn.disabled = false;
		}

		// Hide inspection prefill notice inside Create Maintenance modal.
		const maintAlert = scope.querySelector('#create_maint_inspection_alert');
		if (maintAlert) maintAlert.classList.add('hidden');

		// Hide and clear custom part name inputs across create/edit/complete maintenance modals.
		['create_part_custom_name', 'edit_part_custom_name', 'complete_part_custom_name'].forEach((customId) => {
			const customEl = scope.querySelector(`#${customId}`);
			if (customEl) {
				customEl.value = '';
				customEl.classList.add('hidden');
			}
		});

		// Hide batch asset relocation action button in Locations view.
		const batchRelocateBtn = scope.querySelector('#batch_relocate_btn');
		if (batchRelocateBtn) batchRelocateBtn.classList.add('hidden');

		// Hide non-permanent inline alert banners inside the modal.
		scope.querySelectorAll('.alert, [role="alert"]:not([data-permanent="true"])').forEach((a) => {
			a.classList.add('hidden');
		});
	});

	// 10. Maintenance dynamic partsState reset for whichever prefix belongs to this modal (defined in maintenance/index.blade.php)
	if (window.partsState) {
		['create', 'edit', 'complete'].forEach((prefix) => {
			if (modal.querySelector(`#${prefix}_parts_tbody`)) {
				window.partsState[prefix] = [];
				if (typeof window.renderPartsTable === 'function') {
					window.renderPartsTable(prefix);
				}
			}
		});
	}

	// 11. Clear Add Asset sessionStorage draft when closing Add Asset modal
	if (!modalId || modalId === 'add-asset-modal') {
		try {
			sessionStorage.removeItem('bdes_add_asset_draft');
		} catch (e) {}
	}

	// 12. Dismiss any visible validation error toast banner
	dismissValidationToasts();
}

/**
 * Closes a named modal, resets its form state unless `options.skipReset` is true, cleans prefill query params, and fires `modal:closed`.
 */
window.closeModal = function(name, options = {}) {
	window.ModalStore[name] = false;

	if (!options || !options.skipReset) {
		document.querySelectorAll(`[data-modal-name="${name}"]`).forEach((modal) => {
			window.resetModalForm(modal);
		});
		const byId = document.getElementById(name);
		if (byId && !byId.hasAttribute('data-modal-name')) {
			window.resetModalForm(byId);
		}
	}

	setModalVisibility(name, false);

	// Strip one-time Add Asset prefill query parameters from the URL bar without reloading the page.
	try {
		const url = new URL(window.location.href);
		let changed = false;
		['reopen_add_asset', 'selected_category_id', 'selected_type_id', 'selected_location_id'].forEach((param) => {
			if (url.searchParams.has(param)) {
				url.searchParams.delete(param);
				changed = true;
			}
		});
		if (changed) {
			window.history.replaceState({}, '', url.toString());
		}
	} catch (e) {}

	// Notify listeners that the modal has finished closing.
	window.dispatchEvent(new CustomEvent('modal:closed', { detail: name }));
}

// Fallback: clicking Cancel or Close (X) button inside any modal closes & resets its form
document.addEventListener('click', (e) => {
	const cancelBtn = e.target.closest('button, a');
	// Ignore toast close buttons so dismissing notifications does not reset underlying forms.
	if (!cancelBtn || cancelBtn.classList.contains('bdes-toast-close')) return;

	// Match common cancel/close button text, title, aria-label, or explicit `data-action="cancel"`.
	const text = (cancelBtn.textContent || '').trim().toLowerCase();
	const title = (cancelBtn.getAttribute('title') || '').trim().toLowerCase();
	const ariaLabel = (cancelBtn.getAttribute('aria-label') || '').trim().toLowerCase();

	const isCancelOrClose = text === 'cancel' ||
		title === 'cancel' || title === 'close' ||
		ariaLabel === 'cancel' || ariaLabel === 'close' || ariaLabel === 'close modal' ||
		cancelBtn.dataset.action === 'cancel';

	if (!isCancelOrClose) return;

	// Close & reset standard named modals.
	const namedModal = cancelBtn.closest('[data-modal-name]');
	if (namedModal && namedModal.dataset.modalName) {
		if (namedModal.style.display !== 'none') {
			window.closeModal(namedModal.dataset.modalName);
		}
		return;
	}

	// Reset Alpine-driven or custom fixed overlay modals that manage visibility via x-show.
	const alpineOrCustomModal = cancelBtn.closest('[data-alpine-modal], .fixed.inset-0');
	if (alpineOrCustomModal) {
		window.resetModalForm(alpineOrCustomModal);
	}
});

/**
 * Toggles visibility of `[data-dropdown-menu]` inside the clicked trigger's `[data-dropdown]` wrapper.
 */
window.toggleDropdown = function(triggerEl) {
	const container = triggerEl.closest('[data-dropdown]');
	if (!container) return;
	const menu = container.querySelector('[data-dropdown-menu]');
	if (!menu) return;
	menu.classList.toggle('hidden');
}

/**
 * Hides all open `[data-dropdown-menu]` popovers across the page.
 */
window.closeAllDropdowns = function() {
	document.querySelectorAll('[data-dropdown-menu]').forEach(el => el.classList.add('hidden'));
}

// Close dropdowns on outside click
document.addEventListener('click', (e) => {
	const dropdown = e.target.closest('[data-dropdown]');
	if (!dropdown) {
		window.closeAllDropdowns();
	}
});

// Escape closes any open dropdown, then the topmost open modal.
document.addEventListener('keydown', (e) => {
	if (e.key !== 'Escape') return;

	window.closeAllDropdowns();

	const openModals = Array.from(document.querySelectorAll('[data-modal-name]'))
		.filter((modal) => modal.style.display === 'block');

	const topmost = openModals[openModals.length - 1];
	if (topmost) {
		window.closeModal(topmost.dataset.modalName);
	}
});

// ─── Password Eye Toggle ──────────────────────────────────────────────────────
// Automatically attaches a show/hide eye button to every password input on the
// page, including those injected into modals after the initial DOM load.

function attachEyeToggle(input) {
	// Skip if already processed
	if (input.dataset.eyeAttached) return;
	input.dataset.eyeAttached = 'true';

	// Wrap the input in its own tight, position:relative box. Anchoring to the
	// original parent breaks centering when that parent also holds labels or
	// error text, so the button would drift off the field.
	const wrapper = document.createElement('div');
	wrapper.className = 'password-eye-wrapper';
	wrapper.style.position = 'relative';
	wrapper.style.display = 'block';
	wrapper.style.width = '100%';

	// Move vertical margins from the input to the wrapper so the wrapper's box
	// equals the input's border box (keeps the icon exactly centered).
	const cs = getComputedStyle(input);
	wrapper.style.marginTop = cs.marginTop;
	wrapper.style.marginBottom = cs.marginBottom;
	input.style.marginTop = '0';
	input.style.marginBottom = '0';

	// Insert wrapper right before the input and move the input inside it.
	input.parentNode.insertBefore(wrapper, input);
	wrapper.appendChild(input);

	// Leave room on the right so typed text never sits under the icon
	input.style.paddingRight = '2.75rem';

	// Build the accessible eye toggle button anchored inside the right edge of the input box.
	const btn = document.createElement('button');
	btn.type = 'button';
	btn.tabIndex = -1;
	btn.setAttribute('aria-label', 'Show password');
	btn.title = 'Show password';
	btn.className = 'password-eye-btn text-gray-400 hover:text-gray-600 focus:outline-none transition-colors';
	Object.assign(btn.style, {
		position: 'absolute',
		top: '50%',
		right: '0.75rem',
		transform: 'translateY(-50%)',
		display: 'flex',
		alignItems: 'center',
		justifyContent: 'center',
		width: '1.5rem',
		height: '1.5rem',
		padding: '0',
		background: 'transparent',
		border: '0',
		lineHeight: '1',
		cursor: 'pointer',
		zIndex: '2',
	});
	// Render FontAwesome eye icon (styles loaded via resources/css/app.css).
	btn.innerHTML = '<i class="fas fa-eye text-sm" aria-hidden="true"></i>';

	// Toggle between masked (`password`) and visible (`text`) input types on click.
	btn.addEventListener('click', (e) => {
		e.preventDefault();
		const reveal = input.type === 'password';
		input.type = reveal ? 'text' : 'password';
		btn.querySelector('i').className = (reveal ? 'fas fa-eye-slash' : 'fas fa-eye') + ' text-sm';
		const label = reveal ? 'Hide password' : 'Show password';
		btn.setAttribute('aria-label', label);
		btn.title = label;
		input.focus();
	});

	// Always re-mask on submit so the browser never stores it as plain text
	if (input.form) {
		input.form.addEventListener('submit', () => { input.type = 'password'; });
	}

	wrapper.appendChild(btn);
}

/**
 * Attaches password visibility toggles to all password inputs within `root` (defaults to `document`).
 */
function initPasswordEyeToggles(root) {
	(root || document).querySelectorAll('input[type="password"]').forEach(attachEyeToggle);
}

// MutationObserver catches dynamically injected password inputs (e.g. Alpine modals)
const _eyeObserver = new MutationObserver((mutations) => {
	for (const mutation of mutations) {
		for (const node of mutation.addedNodes) {
			if (node.nodeType !== 1) continue;
			if (node.matches && node.matches('input[type="password"]')) {
				attachEyeToggle(node);
			} else {
				node.querySelectorAll && node.querySelectorAll('input[type="password"]').forEach(attachEyeToggle);
			}
		}
	}
});

/**
 * Starts observing `document.body` for newly added DOM subtrees containing password inputs.
 */
function startEyeObserver() {
	if (document.body) {
		_eyeObserver.observe(document.body, { childList: true, subtree: true });
	}
}

/**
 * Replaces literal `*` characters inside `<label>` text nodes with red `.required-asterisk` spans (styled in resources/css/app.css).
 */
function colorizeAsterisks(root) {
	(root || document).querySelectorAll('label').forEach((label) => {
		for (const node of Array.from(label.childNodes)) {
			if (node.nodeType === Node.TEXT_NODE && node.nodeValue && node.nodeValue.includes('*')) {
				const frag = document.createDocumentFragment();
				const parts = node.nodeValue.split('*');
				parts.forEach((part, idx) => {
					if (part) frag.appendChild(document.createTextNode(part));
					if (idx < parts.length - 1) {
						const star = document.createElement('span');
						star.className = 'text-red-500 required-asterisk font-bold';
						star.textContent = '*';
						frag.appendChild(star);
					}
				});
				label.replaceChild(frag, node);
			}
		}
	});
}

// Run on initial page load (handles both deferred script loading and already-parsed DOM states)
if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', () => {
		captureCleanModalDefaults();
		initPasswordEyeToggles();
		colorizeAsterisks();
		startEyeObserver();
	});
} else {
	captureCleanModalDefaults();
	initPasswordEyeToggles();
	colorizeAsterisks();
	startEyeObserver();
}

// Re-run whenever a modal opens (new inputs may have been added to the DOM)
window.addEventListener('modal:opened', () => {
	// Small delay to let Alpine.js / x-show render the modal content
	setTimeout(() => {
		initPasswordEyeToggles();
		colorizeAsterisks();
	}, 50);
});

// Boot Alpine.js and process all declarative `x-data`, `x-show`, `x-model`, and `x-on` directives in the DOM.
Alpine.start();
