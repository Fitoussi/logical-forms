/*!
 * Settings UI select enhancement uses Tom Select 2.6.2 (Apache-2.0).
 * Dependency notices are included in build/licenses/settings.txt.
 */
import TomSelect from 'tom-select/base';
import removeButton from 'tom-select/plugins/remove_button/plugin.js';

const scriptOwner = document.currentScript?.getAttribute('data-settings-owner');
TomSelect.define('remove_button', removeButton);

/**
 * Scope every lookup to its closest owner, including roots nested in another UI.
 */
function mount(root) {
	if (root.dataset.settingsMounted) return;
	root.dataset.settingsMounted = 'true';
	const prefix = root.dataset.settingsPrefix;
	const strings = JSON.parse(root.dataset.settingsStrings);
	const owned = selector => Array.from(root.querySelectorAll(selector))
		.filter(element => element.closest('[data-settings-owner]') === root);

	owned('select[data-settings-ui-searchable="true"]').forEach(select => {
		if (select.tomselect) return;
		const labelRemoval = (value, item) => {
			const button = item.querySelector('.remove');
			const label = item.querySelector('[data-settings-item-label]');
			if (button && label) button.setAttribute('aria-label', strings.remove_item.replace('%s', label.textContent));
		};
		const multiple = select.multiple;
		const control = new TomSelect(select, {
			create: false,
			controlInput: '<input type="search" autocomplete="off" size="1" />',
			maxOptions: null,
			searchField: ['text'],
			sortField: [{ field: '$order' }],
			closeAfterSelect: !multiple,
			selectOnTab: false,
			onDelete: () => multiple,
			plugins: multiple ? {
				remove_button: {
					title: strings.remove,
					html: options => {
						const button = document.createElement('button');
						button.type = 'button';
						button.className = options.className;
						button.title = options.title;
						button.textContent = '×';
						return button;
					},
				},
			} : {},
			render: {
				item: (data, escape) => '<div><span data-settings-item-label>' + escape(data.text) + '</span></div>',
				no_results: () => {
					const message = document.createElement('div');
					message.className = 'no-results';
					message.textContent = strings.no_results;
					message.setAttribute('role', 'status');
					return message;
				},
			},
			onItemAdd: labelRemoval,
			onItemRemove() { this.focus(); },
		});
		control.wrapper.classList.add(prefix + '-select');
		control.control.querySelectorAll('.item').forEach(item => labelRemoval(null, item));
		select.setAttribute('aria-hidden', 'true');
		control.control_input.setAttribute('placeholder', strings.search);
		control.control_input.setAttribute('aria-autocomplete', 'list');
		['aria-describedby', 'aria-invalid', 'aria-required'].forEach(attribute => {
			if (select.hasAttribute(attribute)) control.control_input.setAttribute(attribute, select.getAttribute(attribute));
		});
		const help = root.querySelector('[id="' + CSS.escape(select.id + '-help') + '"]');
		if (help && select.dataset.settingsUiEnhancedHelp) help.textContent = select.dataset.settingsUiEnhancedHelp;
	});

	const tracked = [];
	owned('form[data-settings-form]').forEach(form => {
		const snapshot = () => JSON.stringify(Array.from(new FormData(form).entries()));
		const initial = snapshot();
		const state = { dirty: false, submitting: false };
		tracked.push(state);
		const update = () => {
			state.dirty = initial !== snapshot();
			form.querySelectorAll('[data-settings-dirty]').forEach(status => {
				if (status.closest('[data-settings-owner]') === root) status.hidden = !state.dirty;
			});
			owned('[data-settings-disable-when-dirty]').forEach(button => { button.disabled = tracked.some(item => item.dirty); });
			root.dispatchEvent(new CustomEvent('settings:dirty', { detail: { form, dirty: state.dirty } }));
		};
		form.addEventListener('input', update);
		form.addEventListener('change', update);
		form.addEventListener('reset', () => {
			setTimeout(() => {
				form.querySelectorAll('select').forEach(select => { if (select.tomselect) select.tomselect.sync(); });
				update();
			}, 0);
		});
		form.addEventListener('invalid', event => {
			const disclosure = event.target.closest('details');
			if (disclosure) disclosure.open = true;
		}, true);
		form.addEventListener('submit', () => { state.submitting = true; });
		update();
	});
	// Multiple owners can request one native browser unload prompt, without click interception.
	window.addEventListener('beforeunload', event => {
		if (tracked.some(state => state.dirty && !state.submitting)) {
			event.preventDefault();
			event.returnValue = '';
		}
	});
}

document.querySelectorAll('[data-settings-owner][data-settings-prefix]').forEach(root => {
	if (scriptOwner && root.dataset.settingsOwner === scriptOwner) mount(root);
});
